<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Commission;
use App\Models\Therapist;
use App\Models\TherapistSchedule;
use App\Services\EndAppointmentEarlyAction;
use App\Services\TherapistScheduleBookingGuard;
use App\Services\TherapistScheduleOverlap;
use App\Services\TherapistShiftRoster;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TherapistPortalController extends Controller
{
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'week_start' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'date' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'view' => ['sometimes', 'required', Rule::in(['day', 'week', 'month'])],
        ]);
        $therapist = $this->authenticatedTherapist($request);
        $today = Carbon::now('Asia/Manila')->toDateString();
        $recurringAvailabilities = $therapist->recurringAvailabilities()
            ->orderBy('day_of_week')
            ->get();
        $recurringByDay = $recurringAvailabilities->keyBy('day_of_week');
        $view = $validated['view'] ?? 'week';
        $selectedDate = $validated['date'] ?? $validated['week_start'] ?? $today;
        $focusDate = Carbon::parse($selectedDate, 'Asia/Manila')->startOfDay();
        $weekStart = Carbon::parse($validated['week_start'] ?? $selectedDate, 'Asia/Manila')
            ->startOfWeek(Carbon::MONDAY);
        $weekEnd = $weekStart->copy()->addDays(6);
        $queueDate = $focusDate->toDateString();
        $monthStart = $focusDate->copy()->startOfMonth();
        $monthEnd = $focusDate->copy()->endOfMonth();
        [$calendarStart, $calendarEnd] = match ($view) {
            'day' => [$focusDate->copy(), $focusDate->copy()],
            'month' => [
                $monthStart->copy()->startOfWeek(Carbon::MONDAY),
                $monthEnd->copy()->endOfWeek(Carbon::SUNDAY),
            ],
            default => [$weekStart->copy(), $weekEnd->copy()],
        };
        $previousDate = (match ($view) {
            'day' => $focusDate->copy()->subDay(),
            'month' => $focusDate->copy()->subMonthNoOverflow(),
            default => $focusDate->copy()->subWeek(),
        })->toDateString();
        $nextDate = (match ($view) {
            'day' => $focusDate->copy()->addDay(),
            'month' => $focusDate->copy()->addMonthNoOverflow(),
            default => $focusDate->copy()->addWeek(),
        })->toDateString();
        $periodLabel = match ($view) {
            'day' => $focusDate->format('l, F j, Y'),
            'month' => $focusDate->format('F Y'),
            default => $weekStart->format('M j').' – '.$weekEnd->format('M j, Y'),
        };
        $defaultScheduleDate = max($today, $focusDate->toDateString());

        $schedules = $therapist->schedules()
            ->whereNotNull('published_at')
            ->whereBetween('schedule_date', [$calendarStart->toDateString(), $calendarEnd->toDateString()])
            ->orderBy('schedule_date')
            ->orderBy('start_time')
            ->get();
        $schedules->loadMissing('shiftType');
        $schedules->each(function (TherapistSchedule $schedule) use ($recurringByDay): void {
            $rule = $recurringByDay->get(Carbon::parse($schedule->schedule_date)->isoWeekday());
            $schedule->setAttribute(
                'effective_start_time',
                $schedule->availability?->start_time ?? $rule?->start_time ?? $schedule->start_time,
            );
            $schedule->setAttribute(
                'effective_end_time',
                $schedule->availability?->end_time ?? $rule?->end_time ?? $schedule->end_time,
            );
        });
        $todaySchedules = $therapist->schedules()
            ->whereNotNull('published_at')
            ->whereDate('schedule_date', $today)
            ->with('shiftType')
            ->get();
        $todaySchedules->each(function (TherapistSchedule $schedule) use ($recurringByDay): void {
            $recurringAvailability = $recurringByDay->get(Carbon::parse($schedule->schedule_date)->isoWeekday());
            $schedule->setAttribute(
                'effective_start_time',
                $schedule->availability?->start_time ?? $recurringAvailability?->start_time ?? $schedule->start_time,
            );
            $schedule->setAttribute(
                'effective_end_time',
                $schedule->availability?->end_time ?? $recurringAvailability?->end_time ?? $schedule->end_time,
            );
        });
        $hasTodaySchedule = $todaySchedules->isNotEmpty();
        $todayNow = Carbon::now('Asia/Manila');
        $currentStatus = $this->currentStatus(
            $therapist,
            $todaySchedules,
            $todayNow,
            $recurringByDay->get($todayNow->isoWeekday()),
        );
        $calendarAppointments = $therapist->appointments()
            ->whereBetween('appointment_date', [$calendarStart->toDateString(), $calendarEnd->toDateString()])
            ->where('appointment_status', '!=', 'cancelled')
            ->with(['customer', 'service'])
            ->orderBy('appointment_date')
            ->orderBy('appointment_time')
            ->orderBy('id')
            ->get();
        $appointmentsByDate = $calendarAppointments->groupBy(
            fn (Appointment $appointment): string => Carbon::parse($appointment->appointment_date)->toDateString(),
        );
        $calendarAppointments->each(function (Appointment $appointment): void {
            $date = Carbon::parse($appointment->appointment_date)->toDateString();
            $start = Carbon::parse($date.' '.$appointment->appointment_time, 'Asia/Manila');
            $end = $appointment->actual_ended_at?->copy()->timezone('Asia/Manila')
                ?? $start->copy()->addMinutes((int) $appointment->service->duration);
            $appointment->setAttribute('calendar_start_time', $start->format('H:i:s'));
            $appointment->setAttribute('calendar_end_time', $end->format('H:i:s'));
        });
        $appointments = $appointmentsByDate->get($queueDate, collect());
        $appointmentHistory = $therapist->appointments()
            ->whereDate('appointment_date', '<=', $today)
            ->whereNotIn('appointment_status', ['pending', 'confirmed', 'arrived', 'in_service'])
            ->with(['customer', 'service'])
            ->orderByDesc('appointment_date')
            ->orderByDesc('appointment_time')
            ->paginate(10, ['*'], 'history_page')
            ->withQueryString();
        $upcomingAppointments = $therapist->appointments()
            ->whereBetween('appointment_date', [
                $today,
                Carbon::parse($today, 'Asia/Manila')->addDays(30)->toDateString(),
            ])
            ->whereIn('appointment_status', ['pending', 'confirmed', 'arrived', 'in_service'])
            ->where(function (Builder $query) use ($today, $todayNow): void {
                $query->whereDate('appointment_date', '>', $today)
                    ->orWhere(function (Builder $todayQuery) use ($today, $todayNow): void {
                        $todayQuery->whereDate('appointment_date', $today)
                            ->where(function (Builder $timeQuery) use ($todayNow): void {
                                $timeQuery->where('appointment_time', '>=', $todayNow->format('H:i:s'))
                                    ->orWhereIn('appointment_status', ['arrived', 'in_service']);
                            });
                    });
            })
            ->with(['customer', 'service'])
            ->orderBy('appointment_date')
            ->orderBy('appointment_time')
            ->orderBy('id')
            ->limit(20)
            ->get();
        $requestSummary = $therapist->scheduleRequests()
            ->selectRaw('status, count(*) as request_count')
            ->groupBy('status')
            ->pluck('request_count', 'status');
        $calendarDays = [];
        for ($day = $calendarStart->copy(); $day->lte($calendarEnd); $day->addDay()) {
            $calendarDays[] = $day->copy();
        }
        $scheduleRequests = $therapist->scheduleRequests()
            ->with('reviewer:id,name')
            ->latest('id')
            ->limit(20)
            ->get();

        return view('therapist-portal', compact(
            'therapist',
            'today',
            'recurringAvailabilities',
            'currentStatus',
            'hasTodaySchedule',
            'todaySchedules',
            'requestSummary',
            'weekStart',
            'weekEnd',
            'view',
            'focusDate',
            'periodLabel',
            'previousDate',
            'nextDate',
            'calendarStart',
            'calendarEnd',
            'calendarDays',
            'queueDate',
            'defaultScheduleDate',
            'schedules',
            'appointmentsByDate',
            'scheduleRequests',
            'appointments',
            'appointmentHistory',
            'upcomingAppointments',
        ));
    }

    /** @param Collection<int, TherapistSchedule> $schedules */
    private function currentStatus(Therapist $therapist, $schedules, Carbon $now, $recurringAvailability = null): string
    {
        if ($therapist->availability_status === 'in_service') {
            return 'in_service';
        }

        if ($schedules->isEmpty()) {
            return 'day_off';
        }

        if ($therapist->availability_status === 'off_duty') {
            return 'off_duty';
        }

        $nowTime = $now->format('H:i:s');
        foreach ($schedules as $schedule) {
            if ($schedule->start_time > $nowTime || $schedule->end_time < $nowTime) {
                continue;
            }

            $availabilityStart = $schedule->availability?->start_time
                ?? $recurringAvailability?->start_time
                ?? $schedule->start_time;
            $availabilityEnd = $schedule->availability?->end_time
                ?? $recurringAvailability?->end_time
                ?? $schedule->end_time;
            if ($availabilityStart <= $nowTime && $availabilityEnd >= $nowTime) {
                return 'available';
            }
        }

        $withinAssignedShift = $schedules->contains(
            fn (TherapistSchedule $schedule): bool => $schedule->start_time <= $nowTime
                && $schedule->end_time >= $nowTime,
        );

        return $withinAssignedShift ? 'unavailable' : 'off_duty';
    }

    public function storeSchedule(
        Request $request,
        TherapistScheduleOverlap $scheduleOverlap,
        TherapistShiftRoster $shiftRoster,
    ): RedirectResponse {
        $therapist = $this->authenticatedTherapist($request);
        $validated = $request->validate($this->scheduleRules());

        $result = DB::transaction(function () use ($therapist, $validated, $scheduleOverlap, $shiftRoster): ?string {
            $lockedTherapist = Therapist::query()
                ->lockForUpdate()
                ->findOrFail($therapist->getKey());
            abort_unless($lockedTherapist->is_active, 403);

            if ($shiftRoster->hasPublishedShift((int) $lockedTherapist->getKey(), $validated['schedule_date'])) {
                return 'published_shift';
            }
            if (! $shiftRoster->recurringAvailabilityFitsSchedule(
                (int) $lockedTherapist->getKey(),
                $validated['schedule_date'],
                $validated['start_time'].':00',
                $validated['end_time'].':00',
            )) {
                return 'recurring_availability';
            }

            if ($scheduleOverlap->exists(
                (int) $lockedTherapist->getKey(),
                $validated['schedule_date'],
                $validated['start_time'].':00',
                $validated['end_time'].':00',
            )) {
                return 'overlap';
            }

            $lockedTherapist->schedules()->create([
                'schedule_date' => $validated['schedule_date'],
                'start_time' => $validated['start_time'].':00',
                'end_time' => $validated['end_time'].':00',
            ]);

            return null;
        });

        if ($result !== null) {
            return back()->withInput()->with('error', $result === 'published_shift'
                ? 'Assigned shifts are managed by your administrator. Submit a schedule request for a change.'
                : ($result === 'recurring_availability'
                    ? 'This shift would not contain your recurring weekly hours.'
                    : 'This overlaps another duty shift.'));
        }

        return back()->with('success', 'Duty shift added successfully.');
    }

    public function updateSchedule(
        Request $request,
        TherapistSchedule $schedule,
        TherapistScheduleOverlap $scheduleOverlap,
        TherapistScheduleBookingGuard $bookingGuard,
        TherapistShiftRoster $shiftRoster,
    ): RedirectResponse {
        $therapist = $this->authenticatedTherapist($request);
        abort_unless((int) $schedule->therapist_id === (int) $therapist->getKey(), 403);
        abort_if($schedule->shift_type !== null, 403, 'Assigned shifts can only be changed by an administrator.');
        $validated = $request->validate($this->scheduleRules());

        $updated = DB::transaction(function () use ($therapist, $schedule, $validated, $scheduleOverlap, $bookingGuard, $shiftRoster): bool {
            $lockedSchedule = TherapistSchedule::query()
                ->lockForUpdate()
                ->findOrFail($schedule->getKey());
            abort_unless((int) $lockedSchedule->therapist_id === (int) $therapist->getKey(), 403);

            $lockedTherapist = Therapist::query()
                ->lockForUpdate()
                ->findOrFail($therapist->getKey());
            abort_unless($lockedTherapist->is_active, 403);

            if ($shiftRoster->hasPublishedShift(
                (int) $lockedTherapist->getKey(),
                $validated['schedule_date'],
                (int) $lockedSchedule->getKey(),
            )) {
                return false;
            }
            if (! $shiftRoster->recurringAvailabilityFitsSchedule(
                (int) $lockedTherapist->getKey(),
                $validated['schedule_date'],
                $validated['start_time'].':00',
                $validated['end_time'].':00',
                $lockedSchedule->availability !== null,
            )) {
                return false;
            }

            if ($bookingGuard->wouldInvalidateAppointments($lockedSchedule, [
                'therapist_id' => (int) $lockedTherapist->getKey(),
                'schedule_date' => $validated['schedule_date'],
                'start_time' => $validated['start_time'].':00',
                'end_time' => $validated['end_time'].':00',
            ])) {
                return false;
            }

            if ($scheduleOverlap->exists(
                (int) $lockedTherapist->getKey(),
                $validated['schedule_date'],
                $validated['start_time'].':00',
                $validated['end_time'].':00',
                (int) $lockedSchedule->getKey(),
            )) {
                return false;
            }

            $lockedSchedule->update([
                'schedule_date' => $validated['schedule_date'],
                'start_time' => $validated['start_time'].':00',
                'end_time' => $validated['end_time'].':00',
            ]);

            return true;
        });

        if (! $updated) {
            return back()->withInput()->with('error', 'This overlaps another duty shift.');
        }

        return back()->with('success', 'Duty shift updated successfully.');
    }

    public function destroySchedule(
        Request $request,
        TherapistSchedule $schedule,
        TherapistScheduleBookingGuard $bookingGuard,
    ): RedirectResponse {
        $therapist = $this->authenticatedTherapist($request);
        abort_unless((int) $schedule->therapist_id === (int) $therapist->getKey(), 403);
        abort_if($schedule->shift_type !== null, 403, 'Assigned shifts can only be changed by an administrator.');
        $today = Carbon::now('Asia/Manila')->toDateString();

        $deleted = DB::transaction(function () use ($therapist, $schedule, $today, $bookingGuard): bool {
            $lockedSchedule = TherapistSchedule::query()
                ->lockForUpdate()
                ->findOrFail($schedule->getKey());
            abort_unless((int) $lockedSchedule->therapist_id === (int) $therapist->getKey(), 403);

            $lockedTherapist = Therapist::query()
                ->lockForUpdate()
                ->findOrFail($therapist->getKey());
            abort_unless($lockedTherapist->is_active, 403);

            if ($lockedSchedule->schedule_date < $today) {
                return false;
            }

            if ($bookingGuard->wouldInvalidateAppointments($lockedSchedule, null)) {
                return false;
            }

            $lockedSchedule->delete();

            return true;
        });

        if (! $deleted) {
            return back()->with('error', 'This shift cannot be removed because it is in the past or is needed for an existing appointment.');
        }

        return back()->with('success', 'Duty shift removed successfully.');
    }

    public function updateAvailability(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'availability_status' => ['required', Rule::in(['available', 'off_duty'])],
        ]);
        $therapist = $this->authenticatedTherapist($request);

        $updated = DB::transaction(function () use ($therapist, $validated): bool {
            $lockedTherapist = Therapist::query()
                ->lockForUpdate()
                ->findOrFail($therapist->getKey());
            abort_unless($lockedTherapist->is_active, 403);

            $hasInServiceAppointment = Appointment::query()
                ->where('therapist_id', $lockedTherapist->getKey())
                ->where('appointment_status', 'in_service')
                ->exists();

            if ($hasInServiceAppointment) {
                return false;
            }

            $lockedTherapist->update(['availability_status' => $validated['availability_status']]);

            return true;
        });

        if (! $updated) {
            return back()->with('error', 'Finish your in-service appointment before changing duty status.');
        }

        return back()->with('success', 'Duty status updated successfully.');
    }

    public function updateScheduleAvailability(
        Request $request,
        TherapistSchedule $schedule,
        TherapistScheduleBookingGuard $bookingGuard,
    ): RedirectResponse {
        $validated = $request->validate([
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
        ]);
        $therapist = $this->authenticatedTherapist($request);
        abort_unless((int) $schedule->therapist_id === (int) $therapist->getKey(), 403);

        $result = DB::transaction(function () use ($schedule, $therapist, $validated, $bookingGuard): ?string {
            $lockedSchedule = TherapistSchedule::query()
                ->lockForUpdate()
                ->findOrFail($schedule->getKey());
            abort_unless((int) $lockedSchedule->therapist_id === (int) $therapist->getKey(), 403);
            abort_unless($lockedSchedule->schedule_date >= Carbon::now('Asia/Manila')->toDateString(), 403);
            abort_unless($lockedSchedule->published_at !== null, 403, 'Only published shifts can be adjusted.');

            $startTime = $validated['start_time'].':00';
            $endTime = $validated['end_time'].':00';
            if ($startTime < $lockedSchedule->start_time || $endTime > $lockedSchedule->end_time) {
                return 'outside_shift';
            }

            $replacement = [
                'therapist_id' => (int) $lockedSchedule->therapist_id,
                'schedule_date' => $lockedSchedule->schedule_date,
                'start_time' => $startTime,
                'end_time' => $endTime,
            ];
            if ($bookingGuard->wouldInvalidateAppointments($lockedSchedule, $replacement)) {
                return 'appointments';
            }

            $lockedSchedule->availability()->updateOrCreate([], [
                'start_time' => $startTime,
                'end_time' => $endTime,
            ]);

            return null;
        });

        if ($result !== null) {
            return back()->withInput()->with('error', $result === 'outside_shift'
                ? 'Available hours must stay inside your assigned shift.'
                : 'These hours would leave an existing appointment outside your availability.');
        }

        return back()->with('success', 'Available hours updated. Cashier booking availability has been refreshed.');
    }

    public function resetScheduleAvailability(
        Request $request,
        TherapistSchedule $schedule,
        TherapistScheduleBookingGuard $bookingGuard,
    ): RedirectResponse {
        $therapist = $this->authenticatedTherapist($request);
        abort_unless((int) $schedule->therapist_id === (int) $therapist->getKey(), 403);
        abort_unless($schedule->schedule_date >= Carbon::now('Asia/Manila')->toDateString(), 403);

        DB::transaction(function () use ($schedule, $therapist, $bookingGuard): void {
            $lockedSchedule = TherapistSchedule::query()->lockForUpdate()->findOrFail($schedule->getKey());
            abort_unless((int) $lockedSchedule->therapist_id === (int) $therapist->getKey(), 403);
            abort_unless($lockedSchedule->published_at !== null, 403, 'Only published shifts can be adjusted.');

            $dayOfWeek = Carbon::parse($lockedSchedule->schedule_date)->isoWeekday();
            $recurring = $therapist->recurringAvailabilities()->where('day_of_week', $dayOfWeek)->first();
            $replacement = [
                'therapist_id' => (int) $lockedSchedule->therapist_id,
                'schedule_date' => $lockedSchedule->schedule_date,
                'start_time' => max($lockedSchedule->start_time, $recurring?->start_time ?? $lockedSchedule->start_time),
                'end_time' => min($lockedSchedule->end_time, $recurring?->end_time ?? $lockedSchedule->end_time),
            ];
            abort_unless(! $bookingGuard->wouldInvalidateAppointments($lockedSchedule, $replacement), 409,
                'Resetting these hours would leave an existing appointment outside the weekly availability.');

            $lockedSchedule->availability()->delete();
        });

        return back()->with('success', 'Dated hours reset to recurring weekly availability or the full assigned shift.');
    }

    public function updateStatus(Request $request, Appointment $appointment): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['in_service', 'service_finished'])],
        ]);
        $therapist = $this->authenticatedTherapist($request);

        $updated = DB::transaction(function () use ($appointment, $therapist, $validated): bool {
            $lockedAppointment = Appointment::query()
                ->lockForUpdate()
                ->findOrFail($appointment->getKey());
            abort_unless((int) $lockedAppointment->therapist_id === (int) $therapist->getKey(), 403);

            $transitions = [
                'arrived' => 'in_service',
                'in_service' => 'service_finished',
            ];
            $nextStatus = $validated['status'];
            if (($transitions[$lockedAppointment->appointment_status] ?? null) !== $nextStatus) {
                return false;
            }

            $lockedTherapist = Therapist::query()
                ->lockForUpdate()
                ->findOrFail($therapist->getKey());
            abort_unless($lockedTherapist->is_active, 403);

            $lockedAppointment->update(['appointment_status' => $nextStatus]);
            $lockedTherapist->update([
                'availability_status' => $nextStatus === 'in_service' ? 'in_service' : 'available',
            ]);

            return true;
        });

        if (! $updated) {
            return back()->with('error', 'That session cannot be moved to the selected status.');
        }

        return back()->with('success', 'Session status updated successfully.');
    }

    public function endEarly(
        Request $request,
        Appointment $appointment,
        EndAppointmentEarlyAction $endAppointmentEarly,
    ): RedirectResponse {
        $validated = $request->validate([
            'early_end_reason' => ['nullable', 'string', 'max:255'],
            'waive_charge' => ['sometimes', 'boolean'],
        ]);
        $therapist = $this->authenticatedTherapist($request);
        $waiveCharge = (bool) ($validated['waive_charge'] ?? false);

        $endedDate = $endAppointmentEarly->handle(
            $appointment,
            $validated['early_end_reason'] ?? null,
            $waiveCharge,
            (int) $therapist->getKey(),
        );

        if ($endedDate === null) {
            return back()->with('error', 'Only unpaid arrived or in-service appointments can be ended early.');
        }

        return back()->with(
            'success',
            $waiveCharge
                ? 'Session cancelled and charge waived. You are available again.'
                : 'Session ended early. The full reserved price still applies, and you are available again.',
        );
    }

    public function commissions(Request $request): View
    {
        $validated = $request->validate([
            'from_date' => ['nullable', 'date_format:Y-m-d', 'required_with:to_date'],
            'to_date' => ['nullable', 'date_format:Y-m-d', 'required_with:from_date', 'after_or_equal:from_date'],
        ]);
        $therapist = $this->authenticatedTherapist($request);
        $today = Carbon::now('Asia/Manila')->toDateString();
        $fromDate = $validated['from_date'] ?? Carbon::now('Asia/Manila')->startOfMonth()->toDateString();
        $toDate = $validated['to_date'] ?? $today;

        $paidCommissions = Commission::query()
            ->where('therapist_id', $therapist->getKey())
            ->whereHas('transactionDetail.transaction', static function (Builder $query): void {
                $query->where('payment_status', 'paid');
            });
        $todayCommission = (clone $paidCommissions)
            ->where('commission_date', $today)
            ->sum('commission_amount');
        $periodCommissions = (clone $paidCommissions)
            ->whereBetween('commission_date', [$fromDate, $toDate]);
        $periodCommission = (clone $periodCommissions)->sum('commission_amount');
        $commissions = $periodCommissions
            ->with('transactionDetail')
            ->orderByDesc('commission_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();
        $therapistCommissionRate = (int) round((float) config('spa.commission_split.therapist') * 100);

        return view('therapist-commissions', compact(
            'therapist',
            'today',
            'fromDate',
            'toDate',
            'todayCommission',
            'periodCommission',
            'commissions',
            'therapistCommissionRate',
        ));
    }

    /**
     * @return array{schedule_date: array<int, string>, start_time: array<int, string>, end_time: array<int, string>}
     */
    private function scheduleRules(): array
    {
        return [
            'schedule_date' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:'.Carbon::now('Asia/Manila')->toDateString(),
            ],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
        ];
    }

    private function authenticatedTherapist(Request $request): Therapist
    {
        $therapist = $request->user()->therapist;
        abort_unless($therapist instanceof Therapist && $therapist->is_active, 403);

        return $therapist;
    }
}
