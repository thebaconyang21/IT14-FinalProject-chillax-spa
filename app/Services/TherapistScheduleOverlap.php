<?php

namespace App\Services;

use App\Models\TherapistSchedule;
use Illuminate\Database\Eloquent\Builder;

class TherapistScheduleOverlap
{
    public function exists(
        int $therapistId,
        string $scheduleDate,
        string $startTime,
        string $endTime,
        ?int $ignoreScheduleId = null,
    ): bool {
        return TherapistSchedule::query()
            ->where('therapist_id', $therapistId)
            ->whereDate('schedule_date', $scheduleDate)
            ->where('start_time', '<', $endTime)
            ->where('end_time', '>', $startTime)
            ->when($ignoreScheduleId !== null, function (Builder $query) use ($ignoreScheduleId): Builder {
                return $query->where('id', '!=', $ignoreScheduleId);
            })
            ->exists();
    }
}
