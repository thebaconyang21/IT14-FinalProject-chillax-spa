<?php

namespace App\Http\Controllers;

use App\Http\Requests\TherapistSchedules\StoreTherapistScheduleRequest;
use App\Http\Requests\TherapistSchedules\UpdateTherapistScheduleRequest;
use App\Models\Therapist;
use App\Models\TherapistSchedule;
use App\Services\TherapistScheduleOverlap;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class TherapistScheduleController extends Controller
{
    public function store(
        StoreTherapistScheduleRequest $request,
        TherapistScheduleOverlap $scheduleOverlap,
    ): RedirectResponse {
        $validated = $request->validated();
        $validated['start_time'] .= ':00';
        $validated['end_time'] .= ':00';

        $created = DB::transaction(function () use ($validated, $scheduleOverlap): bool {
            Therapist::query()
                ->whereKey($validated['therapist_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($scheduleOverlap->exists(
                (int) $validated['therapist_id'],
                $validated['schedule_date'],
                $validated['start_time'],
                $validated['end_time'],
            )) {
                return false;
            }

            TherapistSchedule::create($validated);

            return true;
        });

        if (! $created) {
            return back()->withInput()->with('error', 'This overlaps an existing schedule for this therapist.');
        }

        return redirect()->route('therapists')->with('success', 'Schedule added successfully.');
    }

    public function update(
        UpdateTherapistScheduleRequest $request,
        TherapistSchedule $schedule,
        TherapistScheduleOverlap $scheduleOverlap,
    ): RedirectResponse {
        $validated = $request->validated();
        $validated['start_time'] .= ':00';
        $validated['end_time'] .= ':00';

        $updated = DB::transaction(function () use ($validated, $schedule, $scheduleOverlap): bool {
            $lockedSchedule = TherapistSchedule::query()
                ->lockForUpdate()
                ->findOrFail($schedule->getKey());
            Therapist::query()
                ->whereKey($validated['therapist_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($scheduleOverlap->exists(
                (int) $validated['therapist_id'],
                $validated['schedule_date'],
                $validated['start_time'],
                $validated['end_time'],
                (int) $lockedSchedule->getKey(),
            )) {
                return false;
            }

            $lockedSchedule->update($validated);

            return true;
        });

        if (! $updated) {
            return back()->withInput()->with('error', 'This overlaps an existing schedule for this therapist.');
        }

        return redirect()->route('therapists')->with('success', 'Schedule updated successfully.');
    }

    public function destroy(TherapistSchedule $schedule): RedirectResponse
    {
        $schedule->delete();

        return redirect()->route('therapists')->with('success', 'Schedule archived successfully.');
    }
}
