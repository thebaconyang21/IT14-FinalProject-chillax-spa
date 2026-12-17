<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\ShiftType;
use App\Models\Therapist;
use App\Models\TherapistRecurringAvailability;
use App\Models\TherapistSchedule;
use App\Models\TherapistScheduleRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class TherapistRosterRotation
{
    /**
     * Create draft schedules for each date and shift without changing existing schedules or appointments.
     *
     * @return array{created: int, conflicts: list<string>}
     */
    public function generate(string $startDate, string $endDate): array
    {
        return DB::transaction(function () use ($startDate, $endDate): array {
            $therapists = Therapist::query()->active()->orderBy('id')->lockForUpdate()->get();
            $shifts = ShiftType::query()->orderBy('start_time')->get();
            if ($shifts->isEmpty()) {
                $shifts = collect(config('therapist.shifts', []))->map(
                    fn (array $shift, string $code): object => (object) [
                        'code' => $code,
                        'label' => $shift['label'],
                        'start_time' => $shift['start_time'],
                        'end_time' => $shift['end_time'],
                        'therapist_limit' => config('therapist.therapists_per_shift', 4),
                    ],
                )->values();
            }

            $created = 0;
            $conflicts = [];
            $firstDate = Carbon::parse($startDate)->startOfDay();
            $lastDate = Carbon::parse($endDate)->startOfDay();
            $epoch = Carbon::create(2026, 1, 1)->startOfDay();

            for ($date = $firstDate->copy(); $date->lte($lastDate); $date->addDay()) {
                $dateString = $date->toDateString();
                $existingSchedules = TherapistSchedule::query()
                    ->whereDate('schedule_date', $dateString)
                    ->with(['availability', 'therapist:id,is_active'])
                    ->lockForUpdate()
                    ->get();
                $assignedTherapistIds = $existingSchedules->pluck('therapist_id')->map(fn ($id): int => (int) $id)->all();
                $approvedDaysOffIds = TherapistScheduleRequest::query()
                    ->whereDate('requested_date', $dateString)
                    ->where('request_type', 'day_off')
                    ->where('status', 'approved')
                    ->pluck('therapist_id')
                    ->map(fn ($id): int => (int) $id)
                    ->all();

                foreach ($shifts as $shift) {
                    $limit = (int) ($shift->therapist_limit ?? config('therapist.therapists_per_shift', 4));
                    $shiftSchedules = $existingSchedules->where('shift_type', $shift->code)
                        ->filter(fn (TherapistSchedule $schedule): bool => $schedule->therapist?->is_active ?? false);

                    if ($shiftSchedules->count() > $limit) {
                        $conflicts[] = "{$dateString}: {$shift->label} already exceeds its limit of {$limit}.";

                        continue;
                    }

                    $selectedIds = $shiftSchedules->pluck('therapist_id')->map(fn ($id): int => (int) $id)->all();
                    $shiftStart = substr($shift->start_time, 0, 8);
                    $shiftEnd = substr($shift->end_time, 0, 8);
                    $invalidExisting = $shiftSchedules->first(fn (TherapistSchedule $schedule): bool => ! $this->scheduleFitsAppointments((int) $schedule->therapist_id, $dateString, $schedule->start_time, $schedule->end_time)
                    );
                    if ($invalidExisting !== null) {
                        $conflicts[] = "{$dateString}: an existing {$shift->label} assignment conflicts with an appointment and must be resolved before publishing.";

                        continue;
                    }

                    $needed = max(0, $limit - count($selectedIds));
                    if ($needed === 0) {
                        continue;
                    }

                    $dayOffset = (int) $epoch->diffInDays($date, false);
                    $orderedTherapists = $therapists->values();
                    if ($orderedTherapists->isNotEmpty()) {
                        $count = $orderedTherapists->count();
                        $offset = (($dayOffset % $count) + $count) % $count;
                        $orderedTherapists = $orderedTherapists->concat($orderedTherapists)->slice($offset, $count)->values();
                    }

                    $candidates = $orderedTherapists->filter(function (Therapist $therapist) use (
                        $assignedTherapistIds,
                        $approvedDaysOffIds,
                        $dateString,
                        $shiftStart,
                        $shiftEnd,
                    ): bool {
                        if (in_array((int) $therapist->id, $assignedTherapistIds, true)
                            || in_array((int) $therapist->id, $approvedDaysOffIds, true)) {
                            return false;
                        }

                        $recurring = TherapistRecurringAvailability::query()
                            ->where('therapist_id', $therapist->id)
                            ->where('day_of_week', Carbon::parse($dateString)->isoWeekday())
                            ->first();
                        if ($recurring !== null
                            && ($recurring->start_time < $shiftStart || $recurring->end_time > $shiftEnd)) {
                            return false;
                        }

                        return $this->scheduleFitsAppointments((int) $therapist->id, $dateString, $shiftStart, $shiftEnd);
                    });

                    if ($candidates->count() < $needed) {
                        $conflicts[] = "{$dateString}: {$shift->label} needs {$needed} more therapist(s), but only {$candidates->count()} eligible therapist(s) are available. No assignments were generated for this shift.";

                        continue;
                    }

                    foreach ($candidates->take($needed) as $therapist) {
                        TherapistSchedule::query()->create([
                            'therapist_id' => $therapist->id,
                            'schedule_date' => $dateString,
                            'shift_type' => $shift->code,
                            'start_time' => $shiftStart,
                            'end_time' => $shiftEnd,
                            'published_at' => null,
                        ]);
                        $assignedTherapistIds[] = (int) $therapist->id;
                        $selectedIds[] = (int) $therapist->id;
                        $created++;
                    }
                }
            }

            return ['created' => $created, 'conflicts' => array_values(array_unique($conflicts))];
        });
    }

    private function scheduleFitsAppointments(int $therapistId, string $date, string $startTime, string $endTime): bool
    {
        $appointments = Appointment::query()
            ->where('therapist_id', $therapistId)
            ->whereDate('appointment_date', $date)
            ->whereIn('appointment_status', ['pending', 'confirmed', 'arrived', 'in_service'])
            ->with('service')
            ->lockForUpdate()
            ->get();

        foreach ($appointments as $appointment) {
            $start = Carbon::parse($date.' '.$appointment->appointment_time);
            $end = $appointment->actual_ended_at ?? $start->copy()->addMinutes((int) $appointment->service->duration);
            $shiftStart = Carbon::parse($date.' '.$startTime);
            $shiftEnd = Carbon::parse($date.' '.$endTime);
            if ($start->lt($shiftStart) || $end->gt($shiftEnd)) {
                return false;
            }
        }

        return true;
    }
}
