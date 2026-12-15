<?php

namespace App\Http\Controllers;

use App\Models\Therapist;
use App\Models\TherapistRecurringAvailability;
use App\Models\TherapistSchedule;
use App\Services\TherapistScheduleBookingGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TherapistRecurringAvailabilityController extends Controller
{
    public function store(Request $request, TherapistScheduleBookingGuard $bookingGuard): RedirectResponse
    {
        $validated = $request->validate([
            'day_of_week' => ['required', 'integer', Rule::in([1, 2, 3, 4, 5, 6, 7])],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
        ]);
        $therapist = $request->user()->therapist;
        abort_unless($therapist instanceof Therapist && $therapist->is_active, 403);

        $result = DB::transaction(function () use ($therapist, $validated, $bookingGuard): ?string {
            $lockedTherapist = Therapist::query()
                ->lockForUpdate()
                ->findOrFail($therapist->getKey());
            $schedules = $lockedTherapist->schedules()
                ->where('schedule_date', '>=', Carbon::now('Asia/Manila')->toDateString())
                ->lockForUpdate()
                ->get();
            $startTime = $validated['start_time'].':00';
            $endTime = $validated['end_time'].':00';

            foreach ($schedules as $schedule) {
                if (Carbon::parse($schedule->schedule_date)->isoWeekday() !== (int) $validated['day_of_week']
                    || $schedule->availability !== null) {
                    continue;
                }

                if ($startTime < $schedule->start_time || $endTime > $schedule->end_time) {
                    return 'outside_shift';
                }

                if ($bookingGuard->wouldInvalidateAppointments($schedule, [
                    'therapist_id' => (int) $lockedTherapist->getKey(),
                    'schedule_date' => $schedule->schedule_date,
                    'start_time' => $startTime,
                    'end_time' => $endTime,
                ])) {
                    return 'appointments';
                }
            }

            $lockedTherapist->recurringAvailabilities()->updateOrCreate(
                ['day_of_week' => (int) $validated['day_of_week']],
                ['start_time' => $startTime, 'end_time' => $endTime],
            );

            return null;
        });

        if ($result !== null) {
            return back()->withInput()->with('error', $result === 'outside_shift'
                ? 'These weekly hours must fit inside every assigned shift on that weekday.'
                : 'These weekly hours would leave an existing appointment outside your availability.');
        }

        return back()->with('success', 'Weekly availability saved. Date-specific hours remain unchanged.');
    }

    public function destroy(Request $request, TherapistRecurringAvailability $recurringAvailability): RedirectResponse
    {
        $therapist = $request->user()->therapist;
        abort_unless($therapist instanceof Therapist && $therapist->is_active, 403);
        abort_unless((int) $recurringAvailability->therapist_id === (int) $therapist->getKey(), 403);

        $recurringAvailability->delete();

        return back()->with('success', 'Weekly availability removed. Dated hours and assigned shifts remain unchanged.');
    }
}
