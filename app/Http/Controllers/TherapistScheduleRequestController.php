<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Therapist;
use App\Models\TherapistSchedule;
use App\Models\TherapistScheduleRequest;
use App\Services\TherapistScheduleBookingGuard;
use App\Services\TherapistScheduleOverlap;
use App\Services\TherapistShiftRoster;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TherapistScheduleRequestController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'requested_date' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:'.Carbon::now('Asia/Manila')->toDateString(),
            ],
            'request_type' => ['required', Rule::in(['day_off', 'shift_change', 'availability_change'])],
            'requested_shift' => ['nullable', 'required_if:request_type,shift_change', Rule::in(['afternoon', 'evening'])],
            'requested_start_time' => ['nullable', 'required_if:request_type,availability_change', 'date_format:H:i'],
            'requested_end_time' => ['nullable', 'required_if:request_type,availability_change', 'date_format:H:i', 'after:requested_start_time'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);
        $therapist = $request->user()->therapist;
        abort_unless($therapist instanceof Therapist && $therapist->is_active, 403);

        $result = DB::transaction(function () use ($validated, $request, $therapist): ?string {
            Therapist::query()->whereKey($therapist->getKey())->lockForUpdate()->firstOrFail();
            $scheduleExists = TherapistSchedule::query()
                ->where('therapist_id', $therapist->getKey())
                ->whereDate('schedule_date', $validated['requested_date'])
                ->exists();

            if (! $scheduleExists) {
                return 'schedule_missing';
            }

            $pendingExists = TherapistScheduleRequest::query()
                ->where('therapist_id', $therapist->getKey())
                ->whereDate('requested_date', $validated['requested_date'])
                ->where('status', 'pending')
                ->lockForUpdate()
                ->exists();

            if ($pendingExists) {
                return 'pending_exists';
            }

            TherapistScheduleRequest::create([
                'therapist_id' => $therapist->getKey(),
                'user_id' => $request->user()->getKey(),
                'requested_date' => $validated['requested_date'],
                'request_type' => $validated['request_type'],
                'requested_shift' => $validated['request_type'] === 'shift_change'
                    ? $validated['requested_shift']
                    : null,
                'requested_start_time' => $validated['request_type'] === 'availability_change'
                    ? $validated['requested_start_time']
                    : null,
                'requested_end_time' => $validated['request_type'] === 'availability_change'
                    ? $validated['requested_end_time']
                    : null,
                'reason' => trim($validated['reason']),
            ]);

            return null;
        });

        if ($result !== null) {
            return back()->withInput()->with('error', $this->requestError($result));
        }

        return back()->with('success', 'Schedule request sent to your administrator.');
    }

    public function cancel(Request $request, TherapistScheduleRequest $scheduleRequest): RedirectResponse
    {
        abort_unless((int) $scheduleRequest->user_id === (int) $request->user()->getKey(), 403);

        $cancelled = DB::transaction(function () use ($scheduleRequest): bool {
            $lockedRequest = TherapistScheduleRequest::query()
                ->lockForUpdate()
                ->findOrFail($scheduleRequest->getKey());

            if ($lockedRequest->status !== 'pending') {
                return false;
            }

            $lockedRequest->update(['status' => 'cancelled']);

            return true;
        });

        return $cancelled
            ? back()->with('success', 'Pending schedule request cancelled.')
            : back()->with('error', 'Only pending schedule requests can be cancelled.');
    }

    public function review(
        Request $request,
        TherapistScheduleRequest $scheduleRequest,
        TherapistScheduleBookingGuard $bookingGuard,
        TherapistScheduleOverlap $scheduleOverlap,
        TherapistShiftRoster $shiftRoster,
    ): RedirectResponse {
        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'review_note' => ['nullable', 'string', 'max:500'],
        ]);

        $result = DB::transaction(function () use (
            $request,
            $scheduleRequest,
            $validated,
            $bookingGuard,
            $scheduleOverlap,
            $shiftRoster,
        ): ?string {
            $lockedRequest = TherapistScheduleRequest::query()
                ->lockForUpdate()
                ->findOrFail($scheduleRequest->getKey());
            abort_unless($lockedRequest->status === 'pending', 409, 'This request has already been reviewed.');

            if ($validated['decision'] === 'reject') {
                $this->markReviewed($lockedRequest, $request, 'rejected', $validated['review_note'] ?? null);

                return null;
            }

            $therapist = Therapist::query()
                ->lockForUpdate()
                ->findOrFail($lockedRequest->therapist_id);
            abort_unless($therapist->is_active, 422, 'Inactive therapists cannot have schedule requests approved.');
            $schedule = TherapistSchedule::query()
                ->where('therapist_id', $therapist->getKey())
                ->whereDate('schedule_date', $lockedRequest->requested_date)
                ->lockForUpdate()
                ->first();

            if ($schedule === null) {
                return 'schedule_missing';
            }

            if ($lockedRequest->request_type === 'day_off') {
                if ($bookingGuard->wouldInvalidateAppointments($schedule, null)) {
                    return 'appointments';
                }

                $schedule->delete();
            } elseif ($lockedRequest->request_type === 'shift_change') {
                $shift = $shiftRoster->shift((string) $lockedRequest->requested_shift);
                if ($shift === null) {
                    return 'shift_invalid';
                }

                if (! $shiftRoster->hasRoom(
                    $lockedRequest->requested_date->toDateString(),
                    (string) $lockedRequest->requested_shift,
                    (int) $schedule->getKey(),
                )) {
                    return 'capacity';
                }

                $startTime = $shift['start_time'].':00';
                $endTime = $shift['end_time'].':00';
                if ($scheduleOverlap->exists(
                    (int) $therapist->getKey(),
                    $lockedRequest->requested_date->toDateString(),
                    $startTime,
                    $endTime,
                    (int) $schedule->getKey(),
                )) {
                    return 'overlap';
                }

                $replacement = [
                    'therapist_id' => (int) $therapist->getKey(),
                    'schedule_date' => $lockedRequest->requested_date->toDateString(),
                    'start_time' => $startTime,
                    'end_time' => $endTime,
                ];
                if ($bookingGuard->wouldInvalidateAppointments($schedule, $replacement)) {
                    return 'appointments';
                }
                if ($schedule->availability !== null
                    && ($schedule->availability->start_time < $startTime
                        || $schedule->availability->end_time > $endTime)) {
                    return 'availability';
                }
                if (! $shiftRoster->recurringAvailabilityFitsSchedule(
                    (int) $therapist->getKey(),
                    $lockedRequest->requested_date->toDateString(),
                    $startTime,
                    $endTime,
                    $schedule->availability !== null,
                )) {
                    return 'recurring_availability';
                }

                $schedule->update([
                    'shift_type' => $lockedRequest->requested_shift,
                    'start_time' => $startTime,
                    'end_time' => $endTime,
                ]);
            } else {
                $startTime = $lockedRequest->requested_start_time;
                $endTime = $lockedRequest->requested_end_time;
                if ($startTime < $schedule->start_time || $endTime > $schedule->end_time) {
                    return 'availability_bounds';
                }

                $appointments = Appointment::query()
                    ->where('therapist_id', $therapist->getKey())
                    ->whereDate('appointment_date', $lockedRequest->requested_date)
                    ->whereIn('appointment_status', ['pending', 'confirmed', 'arrived', 'in_service'])
                    ->with('service')
                    ->lockForUpdate()
                    ->get();
                foreach ($appointments as $appointment) {
                    $appointmentStart = Carbon::parse(
                        $lockedRequest->requested_date->toDateString().' '.$appointment->appointment_time
                    )->format('H:i:s');
                    $appointmentEnd = $appointment->actual_ended_at
                        ?? Carbon::parse($appointmentStart)->addMinutes((int) $appointment->service->duration);
                    if ($appointmentStart < $startTime || $appointmentEnd->format('H:i:s') > $endTime) {
                        return 'appointments';
                    }
                }

                $schedule->availability()->updateOrCreate([], [
                    'start_time' => $startTime,
                    'end_time' => $endTime,
                ]);
            }

            $this->markReviewed($lockedRequest, $request, 'approved', $validated['review_note'] ?? null);

            return null;
        });

        if ($result !== null) {
            return back()->with('error', $this->requestError($result));
        }

        return back()->with('success', $validated['decision'] === 'approve'
            ? 'Schedule request approved and published.'
            : 'Schedule request rejected.');
    }

    private function markReviewed(
        TherapistScheduleRequest $scheduleRequest,
        Request $request,
        string $status,
        ?string $note,
    ): void {
        $scheduleRequest->update([
            'status' => $status,
            'reviewed_by' => $request->user()->getKey(),
            'reviewed_at' => now(),
            'review_note' => $note === null ? null : trim($note),
        ]);
    }

    private function requestError(string $reason): string
    {
        return match ($reason) {
            'schedule_missing' => 'No active shift exists for that date, or the schedule changed before this request was reviewed.',
            'pending_exists' => 'You already have a pending request for that date.',
            'appointments' => 'This change would leave an existing appointment outside the therapist schedule.',
            'availability' => 'Published availability falls outside the requested shift. Ask the therapist to update their hours first.',
            'availability_bounds' => 'Requested hours must fit within the assigned shift.',
            'recurring_availability' => 'The requested shift does not contain the therapist’s recurring weekly hours.',
            'capacity' => 'The requested shift already has four therapists assigned for that date.',
            'overlap' => 'The requested shift overlaps another schedule for this therapist.',
            'shift_invalid' => 'The requested shift is no longer available.',
            default => 'The schedule request could not be completed.',
        };
    }
}
