<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\TherapistSchedule;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

class TherapistScheduleBookingGuard
{
    /**
     * Return true when changing or removing a shift would leave an active booking
     * without any schedule that covers its full service duration.
     *
     * @param  array{therapist_id: int|string, schedule_date: string, start_time: string, end_time: string}|null  $replacement
     */
    public function wouldInvalidateAppointments(TherapistSchedule $schedule, ?array $replacement): bool
    {
        return $this->conflictingAppointments($schedule, $replacement)->isNotEmpty();
    }

    /**
     * @param  array{therapist_id: int|string, schedule_date: string, start_time: string, end_time: string}|null  $replacement
     * @return Collection<int, Appointment>
     */
    public function conflictingAppointments(TherapistSchedule $schedule, ?array $replacement): Collection
    {
        $conflicts = new Collection;
        $schedule->loadMissing(['availability', 'therapist.recurringAvailabilities']);
        $appointments = Appointment::query()
            ->where('therapist_id', $schedule->therapist_id)
            ->whereDate('appointment_date', $schedule->schedule_date)
            ->whereIn('appointment_status', ['pending', 'confirmed', 'arrived', 'in_service'])
            ->with(['service', 'customer'])
            ->lockForUpdate()
            ->get();

        foreach ($appointments as $appointment) {
            $date = Carbon::parse($appointment->appointment_date)->toDateString();
            $start = Carbon::parse($date.' '.$appointment->appointment_time);
            $end = $appointment->actual_ended_at
                ?? $start->copy()->addMinutes((int) $appointment->service->duration);

            $coveredByAnotherSchedule = TherapistSchedule::query()
                ->with(['availability', 'therapist.recurringAvailabilities'])
                ->where('therapist_id', $schedule->therapist_id)
                ->whereDate('schedule_date', $date)
                ->where('id', '!=', $schedule->getKey())
                ->whereNotNull('published_at')
                ->get()
                ->contains(fn (TherapistSchedule $otherSchedule): bool => $this->scheduleCovers(
                    $otherSchedule,
                    $date,
                    $start,
                    $end,
                ));

            if ($coveredByAnotherSchedule || $this->replacementCovers($replacement, $schedule, $date, $start, $end)) {
                continue;
            }

            $appointment->setAttribute('conflicting_schedule_id', $schedule->getKey());
            $conflicts->push($appointment);
        }

        return $conflicts;
    }

    /**
     * @param  array{therapist_id: int|string, schedule_date: string, start_time: string, end_time: string}|null  $replacement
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

        $replacementStartTime = $replacement['start_time'];
        $replacementEndTime = $replacement['end_time'];
        $availability = $schedule->availability;
        $recurring = $schedule->therapist?->recurringAvailabilities
            ?->firstWhere('day_of_week', Carbon::parse($date)->isoWeekday());
        $availabilityStart = $availability?->start_time ?? $recurring?->start_time;
        $availabilityEnd = $availability?->end_time ?? $recurring?->end_time;
        if ($availabilityStart !== null) {
            $replacementStartTime = max($replacementStartTime, $availabilityStart);
        }
        if ($availabilityEnd !== null) {
            $replacementEndTime = min($replacementEndTime, $availabilityEnd);
        }

        $replacementStart = Carbon::parse($date.' '.$replacementStartTime);
        $replacementEnd = Carbon::parse($date.' '.$replacementEndTime);

        return $replacementStart->lte($start) && $replacementEnd->gte($end);
    }

    private function scheduleCovers(TherapistSchedule $schedule, string $date, Carbon $start, Carbon $end): bool
    {
        $recurring = $schedule->therapist?->recurringAvailabilities
            ?->firstWhere('day_of_week', Carbon::parse($date)->isoWeekday());
        $availabilityStart = $schedule->availability?->start_time ?? $recurring?->start_time;
        $availabilityEnd = $schedule->availability?->end_time ?? $recurring?->end_time;
        $scheduleStart = max($schedule->start_time, $availabilityStart ?? $schedule->start_time);
        $scheduleEnd = min($schedule->end_time, $availabilityEnd ?? $schedule->end_time);

        return Carbon::parse($date.' '.$scheduleStart)->lte($start)
            && Carbon::parse($date.' '.$scheduleEnd)->gte($end);
    }
}
