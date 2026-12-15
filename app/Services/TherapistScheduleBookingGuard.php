<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\TherapistSchedule;
use Illuminate\Support\Carbon;

class TherapistScheduleBookingGuard
{
    /**
     * Return true when changing or removing a shift would leave an active booking
     * without any schedule that covers its full service duration.
     *
     * @param array{therapist_id: int|string, schedule_date: string, start_time: string, end_time: string}|null $replacement
     */
    public function wouldInvalidateAppointments(TherapistSchedule $schedule, ?array $replacement): bool
    {
        $appointments = Appointment::query()
            ->where('therapist_id', $schedule->therapist_id)
            ->whereDate('appointment_date', $schedule->schedule_date)
            ->whereIn('appointment_status', ['pending', 'confirmed', 'arrived', 'in_service'])
            ->with('service')
            ->lockForUpdate()
            ->get();

        foreach ($appointments as $appointment) {
            $date = Carbon::parse($appointment->appointment_date)->toDateString();
            $start = Carbon::parse($date.' '.$appointment->appointment_time);
            $end = $appointment->actual_ended_at
                ?? $start->copy()->addMinutes((int) $appointment->service->duration);

            $coveredByAnotherSchedule = TherapistSchedule::query()
                ->where('therapist_id', $schedule->therapist_id)
                ->whereDate('schedule_date', $date)
                ->where('id', '!=', $schedule->getKey())
                ->where('start_time', '<=', $start->format('H:i:s'))
                ->where('end_time', '>=', $end->format('H:i:s'))
                ->exists();

            if ($coveredByAnotherSchedule || $this->replacementCovers($replacement, $schedule, $date, $start, $end)) {
                continue;
            }

            return true;
        }

        return false;
    }

    /**
     * @param array{therapist_id: int|string, schedule_date: string, start_time: string, end_time: string}|null $replacement
     */
    private function replacementCovers(
        ?array $replacement,
        TherapistSchedule $schedule,
        string $date,
        Carbon $start,
        Carbon $end,
    ): bool {
        if ($replacement === null
            || (int) $replacement['therapist_id'] !== (int) $schedule->therapist_id
            || Carbon::parse($replacement['schedule_date'])->toDateString() !== $date) {
            return false;
        }

        $replacementStart = Carbon::parse($date.' '.$replacement['start_time']);
        $replacementEnd = Carbon::parse($date.' '.$replacement['end_time']);

        return $replacementStart->lte($start) && $replacementEnd->gte($end);
    }
}
