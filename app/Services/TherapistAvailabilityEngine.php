<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Therapist;
use Illuminate\Support\Carbon;

/**
 * Computes therapist status and validates appointment windows against their
 * assigned shift, published availability, approved absences, and appointments.
 */
class TherapistAvailabilityEngine
{
    public function __construct(private readonly AppointmentScheduler $scheduler) {}

    public function statusNow(Therapist $therapist, ?Carbon $now = null): string
    {
        $now ??= Carbon::now('Asia/Manila');
        $date = $now->copy()->toDateString();
        if ($this->hasCurrentAppointment($therapist, $now)) {
            return 'in_service';
        }

        $schedules = $therapist->schedules()
            ->whereDate('schedule_date', $date)
            ->get();

        if ($schedules->isEmpty()) {
            return 'day_off';
        }

        if ($therapist->availability_status === 'in_service') {
            return 'in_service';
        }

        if ($therapist->availability_status === 'off_duty') {
            return 'off_duty';
        }

        foreach ($schedules as $schedule) {
            $start = Carbon::parse($date.' '.$schedule->start_time, $now->timezone);
            $end = Carbon::parse($date.' '.$schedule->end_time, $now->timezone);

            if ($now->lt($start) || $now->gte($end)) {
                continue;
            }

            $availabilityStart = Carbon::parse($date.' '.max(
                $schedule->start_time,
                $schedule->availability?->start_time ?? $schedule->start_time,
            ), $now->timezone);
            $availabilityEnd = Carbon::parse($date.' '.min(
                $schedule->end_time,
                $schedule->availability?->end_time ?? $schedule->end_time,
            ), $now->timezone);
            if ($now->gte($availabilityStart) && $now->lt($availabilityEnd)) {
                return 'available';
            }

            return 'unavailable';
        }

        return 'off_duty';
    }

    public function canBook(
        Therapist $therapist,
        string $date,
        string $startTime,
        int $durationMinutes,
        ?int $ignoreAppointmentId = null,
    ): bool {
        if ($durationMinutes <= 0) {
            return false;
        }

        $start = Carbon::parse($date.' '.$startTime);
        $end = $start->copy()->addMinutes($durationMinutes);

        return $this->scheduler->therapistIsFree($therapist, $date, $start, $end, $ignoreAppointmentId);
    }

    public function statusForWindow(
        Therapist $therapist,
        string $date,
        string $startTime,
        int $durationMinutes,
        ?int $ignoreAppointmentId = null,
    ): string {
        $start = Carbon::parse($date.' '.$startTime);
        $end = $start->copy()->addMinutes(max(0, $durationMinutes));

        if ($this->scheduler->hasConflictingAppointment($therapist, $date, $start, $end, $ignoreAppointmentId)) {
            return 'in_service';
        }

        if ($this->scheduler->isBlocked($therapist, $date, $start, $end)
            || ! $this->scheduler->fitsPublishedAvailability($therapist, $date, $start, $end)) {
            return 'unavailable';
        }

        return 'available';
    }

    public function freeSlots(
        Therapist $therapist,
        string $date,
        int $durationMinutes,
        int $intervalMinutes = 30,
    ): array {
        if ($durationMinutes <= 0 || $intervalMinutes <= 0) {
            return [];
        }

        $slots = [];
        $schedules = $therapist->schedules()->whereDate('schedule_date', $date)->get();
        foreach ($schedules as $schedule) {
            $start = Carbon::parse($date.' '.($schedule->availability?->start_time ?? $schedule->start_time));
            $end = Carbon::parse($date.' '.($schedule->availability?->end_time ?? $schedule->end_time));
            for ($slot = $start->copy(); $slot->copy()->addMinutes($durationMinutes)->lte($end); $slot->addMinutes($intervalMinutes)) {
                if ($this->canBook($therapist, $date, $slot->format('H:i:s'), $durationMinutes)) {
                    $slots[] = $slot->format('H:i');
                }
            }
        }

        return array_values(array_unique($slots));
    }

    private function hasCurrentAppointment(Therapist $therapist, Carbon $now): bool
    {
        return $therapist->appointments()
            ->whereDate('appointment_date', $now->toDateString())
            ->whereIn('appointment_status', ['arrived', 'in_service'])
            ->with('service')
            ->get()
            ->contains(function (Appointment $appointment) use ($now): bool {
                $start = Carbon::parse(
                    Carbon::parse($appointment->appointment_date)->toDateString().' '.$appointment->appointment_time,
                    $now->timezone,
                );
                $end = $appointment->actual_ended_at
                    ? Carbon::parse($appointment->actual_ended_at, $now->timezone)
                    : $start->copy()->addMinutes((int) $appointment->service->duration);

                return $now->gte($start) && $now->lt($end);
            });
    }
}
