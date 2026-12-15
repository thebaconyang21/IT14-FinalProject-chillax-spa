<?php

namespace App\Services;

use App\Models\TherapistSchedule;
use Illuminate\Database\Eloquent\Builder;

class TherapistShiftRoster
{
    /** @return array{label: string, start_time: string, end_time: string}|null */
    public function shift(string $type): ?array
    {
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

        return $assignedCount < (int) config('therapist.therapists_per_shift', 4);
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
}
