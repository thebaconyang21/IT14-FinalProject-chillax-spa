<?php

namespace App\Services;

use App\Models\ShiftType;
use App\Models\TherapistRecurringAvailability;
use App\Models\TherapistSchedule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class TherapistShiftRoster
{
    /** @return array{label: string, start_time: string, end_time: string}|null */
    public function shift(string $type): ?array
    {
        $record = ShiftType::query()->where('code', $type)->first();
        if ($record !== null) {
            return [
                'label' => $record->label,
                'start_time' => substr($record->start_time, 0, 5),
                'end_time' => substr($record->end_time, 0, 5),
                'therapist_limit' => $record->therapist_limit,
            ];
        }

        $shift = config("therapist.shifts.{$type}");

        return is_array($shift) ? $shift : null;
    }

    public function hasRoom(string $date, string $type, ?int $ignoreScheduleId = null): bool
    {
        $assignedCount = TherapistSchedule::query()
            ->where('schedule_date', $date)
            ->where('shift_type', $type)
            ->whereHas('therapist', static fn (Builder $query) => $query->where('is_active', true))
            ->when($ignoreScheduleId !== null, function (Builder $query) use ($ignoreScheduleId): void {
                $query->where('id', '!=', $ignoreScheduleId);
            })
            ->lockForUpdate()
            ->get()
            ->count();

        $limit = ShiftType::query()->where('code', $type)->value('therapist_limit')
            ?? config('therapist.therapists_per_shift', 4);

        return $assignedCount < (int) $limit;
    }

    public function therapistAlreadyAssigned(
        int $therapistId,
        string $date,
        ?int $ignoreScheduleId = null,
    ): bool {
        return TherapistSchedule::query()
            ->where('therapist_id', $therapistId)
            ->where('schedule_date', $date)
            ->when($ignoreScheduleId !== null, function (Builder $query) use ($ignoreScheduleId): void {
                $query->where('id', '!=', $ignoreScheduleId);
            })
            ->lockForUpdate()
            ->exists();
    }

    public function hasPublishedShift(int $therapistId, string $date, ?int $ignoreScheduleId = null): bool
    {
        return TherapistSchedule::query()
            ->where('therapist_id', $therapistId)
            ->where('schedule_date', $date)
            ->whereNotNull('shift_type')
            ->when($ignoreScheduleId !== null, function (Builder $query) use ($ignoreScheduleId): void {
                $query->where('id', '!=', $ignoreScheduleId);
            })
            ->exists();
    }

    public function recurringAvailabilityFitsSchedule(
        int $therapistId,
        string $date,
        string $startTime,
        string $endTime,
        bool $hasDateSpecificOverride = false,
    ): bool {
        if ($hasDateSpecificOverride) {
            return true;
        }

        $dayOfWeek = Carbon::parse($date)->isoWeekday();
        $recurring = TherapistRecurringAvailability::query()
            ->where('therapist_id', $therapistId)
            ->where('day_of_week', $dayOfWeek)
            ->first();

        return $recurring === null
            || ($recurring->start_time >= $startTime && $recurring->end_time <= $endTime);
    }
}
