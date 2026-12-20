<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Service;
use App\Models\Therapist;
use App\Models\TherapistSchedule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class AppointmentScheduler
{
    public function endTime(Service $service, string $date, string $time): Carbon
    {
        return Carbon::parse($date.' '.$time)->addMinutes((int) $service->duration);
    }

    public function isHappyHour(string $date, string $time): bool
    {
        $time = Carbon::parse($time)->format('H:i');

        return $time >= config('spa.happy_hour.start')
            && $time < config('spa.happy_hour.end');
    }

    public function priceFor(Service $service, string $date, string $time): ?float
    {
        $price = $this->isHappyHour($date, $time) ? $service->happy_hour_price : $service->regular_price;

        return $price === null ? null : (float) $price;
    }

    public function therapistIsFree(
        Therapist $therapist,
        string $date,
        Carbon $start,
        Carbon $end,
        ?int $ignoreAppointmentId = null,
    ): bool {
        $date = Carbon::parse($date)->toDateString();
        if ($this->isBlocked($therapist, $date, $start, $end)
            || ! $this->fitsSchedule($therapist, $date, $start, $end)
            || ($date === Carbon::now('Asia/Manila')->toDateString()
                && $therapist->availability_status === 'in_service'
                && ! $this->hasInServiceAppointment($therapist, $date))) {
            return false;
        }

        return ! $this->hasAppointmentOverlap($therapist, $date, $start, $end, $ignoreAppointmentId);
    }

    public function availabilityStatus(
        Therapist $therapist,
        string $date,
        Carbon $start,
        Carbon $end,
        ?int $ignoreAppointmentId = null,
    ): string {
        $date = Carbon::parse($date)->toDateString();

        if ($this->hasAppointmentOverlap($therapist, $date, $start, $end, $ignoreAppointmentId)) {
            return 'booked';
        }

        if ($date === Carbon::now('Asia/Manila')->toDateString()
            && $therapist->availability_status === 'in_service'
            && ! $this->hasInServiceAppointment($therapist, $date)) {
            return 'booked';
        }

        if ($this->isBlocked($therapist, $date, $start, $end)
            || ! $this->fitsPublishedAvailability($therapist, $date, $start, $end)) {
            return 'unavailable';
        }

        return 'free';
    }

    public function fitsPublishedAvailability(Therapist $therapist, string $date, Carbon $start, Carbon $end): bool
    {
        return $this->fitsSchedule($therapist, Carbon::parse($date)->toDateString(), $start, $end);
    }

    public function hasConflictingAppointment(
        Therapist $therapist,
        string $date,
        Carbon $start,
        Carbon $end,
        ?int $ignoreAppointmentId = null,
    ): bool {
        return $this->hasAppointmentOverlap(
            $therapist,
            Carbon::parse($date)->toDateString(),
            $start,
            $end,
            $ignoreAppointmentId,
        );
    }

    public function isBlocked(Therapist $therapist, string $date, Carbon $start, Carbon $end): bool
    {
        return false;
    }

    private function fitsSchedule(Therapist $therapist, string $date, Carbon $start, Carbon $end): bool
    {
        $schedules = $therapist->relationLoaded('schedules')
            ? $therapist->schedules->whereNotNull('published_at')
            : $therapist->schedules()->whereDate('schedule_date', $date)->whereNotNull('published_at')->get();
        $schedules->loadMissing('availability');
        $dayOfWeek = Carbon::parse($date)->isoWeekday();
        $recurringAvailability = $therapist->relationLoaded('recurringAvailabilities')
            ? $therapist->recurringAvailabilities->firstWhere('day_of_week', $dayOfWeek)
            : $therapist->recurringAvailabilities()->where('day_of_week', $dayOfWeek)->first();
        $fitsSchedule = $schedules->contains(function (TherapistSchedule $schedule) use ($date, $start, $end, $recurringAvailability): bool {
            if (Carbon::parse($schedule->schedule_date)->toDateString() !== $date) {
                return false;
            }

            $availabilityStart = $schedule->availability?->start_time ?? $recurringAvailability?->start_time ?? $schedule->start_time;
            $availabilityEnd = $schedule->availability?->end_time ?? $recurringAvailability?->end_time ?? $schedule->end_time;
            $scheduleStart = Carbon::parse($date.' '.max($schedule->start_time, $availabilityStart));
            $scheduleEnd = Carbon::parse($date.' '.min($schedule->end_time, $availabilityEnd));

            return $scheduleStart->lte($start) && $scheduleEnd->gte($end);
        });

        return $fitsSchedule;
    }

    private function hasAppointmentOverlap(
        Therapist $therapist,
        string $date,
        Carbon $start,
        Carbon $end,
        ?int $ignoreAppointmentId,
    ): bool {
        if ($therapist->relationLoaded('appointments')) {
            $appointments = $therapist->appointments;
            $appointments->loadMissing('service');
        } else {
            $appointments = $therapist->appointments()
                ->join('services', 'services.id', '=', 'appointments.service_id')
                ->whereDate('appointments.appointment_date', $date)
                ->where('appointments.appointment_status', '!=', 'cancelled')
                ->select('appointments.*', 'services.duration as service_duration')
                ->get();
        }

        foreach ($appointments as $appointment) {
            if ($appointment->id === $ignoreAppointmentId
                || $appointment->appointment_status === 'cancelled'
                || Carbon::parse($appointment->appointment_date)->toDateString() !== $date) {
                continue;
            }

            $existingStart = Carbon::parse($date.' '.$appointment->appointment_time);
            $duration = (int) ($appointment->getAttribute('service_duration') ?? $appointment->service->duration);
            $existingEnd = $appointment->actual_ended_at !== null
                ? Carbon::parse($appointment->actual_ended_at)
                : $existingStart->copy()->addMinutes($duration);

            if ($existingStart->lt($end) && $existingEnd->gt($start)) {
                return true;
            }
        }

        return false;
    }

    private function hasInServiceAppointment(Therapist $therapist, string $date): bool
    {
        $appointments = $therapist->relationLoaded('appointments')
            ? $therapist->appointments
            : $therapist->appointments()
                ->whereDate('appointment_date', $date)
                ->where('appointment_status', 'in_service')
                ->get();

        return $appointments->contains(function (Appointment $appointment) use ($date): bool {
            return $appointment->appointment_status === 'in_service'
                && Carbon::parse($appointment->appointment_date)->toDateString() === $date;
        });
    }

    /**
     * @return Collection<int, Therapist>
     */
    public function availableTherapists(
        Service $service,
        string $date,
        string $time,
        ?int $ignoreAppointmentId = null,
    ): Collection {
        $date = Carbon::parse($date)->toDateString();
        $start = Carbon::parse($date.' '.$time);
        $end = $this->endTime($service, $date, $time);

        $therapists = Therapist::query()
            ->active()
            ->when($date === Carbon::now('Asia/Manila')->toDateString(), function (Builder $query): void {
                $query->where('availability_status', '!=', 'off_duty');
            })
            ->with([
                'recurringAvailabilities',
                'schedules' => static function (HasMany $query) use ($date): void {
                    $query->whereDate('schedule_date', $date);
                },
                'appointments' => static function (HasMany $query) use ($date): void {
                    $query->whereDate('appointment_date', $date)
                        ->where('appointment_status', '!=', 'cancelled')
                        ->with('service');
                },
            ])
            ->get();

        return $therapists
            ->filter(fn (Therapist $therapist): bool => $this->therapistIsFree(
                $therapist,
                $date,
                $start,
                $end,
                $ignoreAppointmentId,
            ))
            ->values();
    }
}
