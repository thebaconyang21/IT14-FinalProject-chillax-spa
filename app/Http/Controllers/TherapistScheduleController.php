<?php

namespace App\Http\Controllers;

use App\Http\Requests\TherapistSchedules\StoreTherapistScheduleRequest;
use App\Http\Requests\TherapistSchedules\UpdateTherapistScheduleRequest;
use App\Models\Therapist;
use App\Models\TherapistSchedule;
use App\Services\TherapistScheduleOverlap;
use App\Services\TherapistScheduleBookingGuard;
use App\Services\TherapistShiftRoster;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class TherapistScheduleController extends Controller
{
    public function store(
        StoreTherapistScheduleRequest $request,
        TherapistScheduleOverlap $scheduleOverlap,
        TherapistShiftRoster $shiftRoster,
    ): RedirectResponse {
        $validated = $request->validated();
        $shiftType = $validated['shift_type'] ?? null;
        $shift = $shiftType !== null ? $shiftRoster->shift($shiftType) : null;
        $validated['shift_type'] = $shiftType;
        $validated['start_time'] = ($shift['start_time'] ?? $validated['start_time']).':00';
        $validated['end_time'] = ($shift['end_time'] ?? $validated['end_time']).':00';

        $result = DB::transaction(function () use ($validated, $scheduleOverlap, $shiftRoster): ?string {
            $therapist = Therapist::query()
                ->whereKey($validated['therapist_id'])
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless($therapist->is_active, 422, 'Inactive therapists cannot be assigned to a shift.');

            if (! $shiftRoster->recurringAvailabilityFitsSchedule(
                (int) $therapist->getKey(),
                $validated['schedule_date'],
                $validated['start_time'],
                $validated['end_time'],
            )) {
                return 'recurring_availability';
            }

            if ($validated['shift_type'] !== null) {
                if (! $shiftRoster->hasRoom($validated['schedule_date'], $validated['shift_type'])) {
                    return 'capacity';
                }
            }
            if ($validated['shift_type'] !== null
                && $shiftRoster->therapistAlreadyAssigned((int) $therapist->getKey(), $validated['schedule_date'])) {
                return 'assigned';
            }
            if ($validated['shift_type'] === null
                && $shiftRoster->hasPublishedShift((int) $therapist->getKey(), $validated['schedule_date'])) {
                return 'assigned';
            }

            if ($scheduleOverlap->exists(
                (int) $validated['therapist_id'],
                $validated['schedule_date'],
                $validated['start_time'],
                $validated['end_time'],
            )) {
                return 'overlap';
            }

            TherapistSchedule::create($validated);

            return null;
        });

        if ($result !== null) {
            return back()->withInput()->with('error', $this->scheduleError($result));
        }

        return redirect()->route('therapists')->with('success', 'Schedule added successfully.');
    }

    public function update(
        UpdateTherapistScheduleRequest $request,
        TherapistSchedule $schedule,
        TherapistScheduleOverlap $scheduleOverlap,
        TherapistScheduleBookingGuard $bookingGuard,
        TherapistShiftRoster $shiftRoster,
    ): RedirectResponse {
        $validated = $request->validated();
        $shiftType = $validated['shift_type'] ?? null;
        $shift = $shiftType !== null ? $shiftRoster->shift($shiftType) : null;
        $validated['shift_type'] = $shiftType;
        $validated['start_time'] = ($shift['start_time'] ?? $validated['start_time']).':00';
        $validated['end_time'] = ($shift['end_time'] ?? $validated['end_time']).':00';

        $result = DB::transaction(function () use ($validated, $schedule, $scheduleOverlap, $bookingGuard, $shiftRoster): ?string {
            $lockedSchedule = TherapistSchedule::query()
                ->lockForUpdate()
                ->findOrFail($schedule->getKey());
            $lockedTherapists = Therapist::query()
                ->whereIn('id', [$lockedSchedule->therapist_id, $validated['therapist_id']])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            $therapist = $lockedTherapists->get($validated['therapist_id']);
            abort_if($therapist === null, 404);
            abort_unless($therapist->is_active, 422, 'Inactive therapists cannot be assigned to a shift.');

            if ($bookingGuard->wouldInvalidateAppointments($lockedSchedule, $validated)) {
                return 'appointments';
            }
            if ($lockedSchedule->availability !== null
                && ($lockedSchedule->availability->start_time < $validated['start_time']
                    || $lockedSchedule->availability->end_time > $validated['end_time'])) {
                return 'availability';
            }
            if (! $shiftRoster->recurringAvailabilityFitsSchedule(
                (int) $therapist->getKey(),
                $validated['schedule_date'],
                $validated['start_time'],
                $validated['end_time'],
                $lockedSchedule->availability !== null,
            )) {
                return 'recurring_availability';
            }

            if ($validated['shift_type'] !== null) {
                if (! $shiftRoster->hasRoom(
                    $validated['schedule_date'],
                    $validated['shift_type'],
                    (int) $lockedSchedule->getKey(),
                )) {
                    return 'capacity';
                }

            }
            if ($validated['shift_type'] !== null && $shiftRoster->therapistAlreadyAssigned(
                (int) $therapist->getKey(),
                $validated['schedule_date'],
                (int) $lockedSchedule->getKey(),
            )) {
                return 'assigned';
            }
            if ($validated['shift_type'] === null && $shiftRoster->hasPublishedShift(
                (int) $therapist->getKey(),
                $validated['schedule_date'],
                (int) $lockedSchedule->getKey(),
            )) {
                return 'assigned';
            }

            if ($scheduleOverlap->exists(
                (int) $validated['therapist_id'],
                $validated['schedule_date'],
                $validated['start_time'],
                $validated['end_time'],
                (int) $lockedSchedule->getKey(),
            )) {
                return 'overlap';
            }

            $lockedSchedule->update($validated);

            return null;
        });

        if ($result !== null) {
            return back()->withInput()->with('error', $this->scheduleError($result));
        }

        return redirect()->route('therapists')->with('success', 'Schedule updated successfully.');
    }

    public function destroy(
        TherapistSchedule $schedule,
        TherapistScheduleBookingGuard $bookingGuard,
    ): RedirectResponse
    {
        $canDelete = DB::transaction(function () use ($schedule, $bookingGuard): bool {
            $lockedSchedule = TherapistSchedule::query()
                ->lockForUpdate()
                ->findOrFail($schedule->getKey());

            if ($bookingGuard->wouldInvalidateAppointments($lockedSchedule, null)) {
                return false;
            }

            $lockedSchedule->delete();

            return true;
        });

        if (! $canDelete) {
            return back()->with('error', 'This shift cannot be removed while it is needed for an existing appointment.');
        }

        return redirect()->route('therapists')->with('success', 'Schedule archived successfully.');
    }

    private function scheduleError(string $reason): string
    {
        return match ($reason) {
            'capacity' => 'This shift already has four therapists assigned for that date.',
            'assigned' => 'This therapist already has a shift assigned for that date.',
            'appointments' => 'This change would leave an existing appointment outside the therapist schedule.',
            'availability' => 'This change would place published availability outside the assigned shift. Ask the therapist to update their hours first.',
            'recurring_availability' => 'This shift would not contain the therapist’s recurring weekly hours.',
            default => 'This overlaps an existing schedule for this therapist.',
        };
    }
}
