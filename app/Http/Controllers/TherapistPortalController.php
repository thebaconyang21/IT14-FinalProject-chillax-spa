<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Commission;
use App\Models\Therapist;
use App\Models\TherapistSchedule;
use App\Services\EndAppointmentEarlyAction;
use App\Services\TherapistScheduleOverlap;
use Illuminate\Database\Eloquent\Builder;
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
        ]);
        $therapist = $this->authenticatedTherapist($request);
        $today = Carbon::now('Asia/Manila')->toDateString();
        $weekStart = Carbon::parse($validated['week_start'] ?? $today, 'Asia/Manila')
            ->startOfWeek(Carbon::MONDAY);
        $weekEnd = $weekStart->copy()->addDays(6);
        $queueDate = $validated['date'] ?? $today;
        $defaultScheduleDate = max($today, $weekStart->toDateString());

        $schedules = $therapist->schedules()
            ->whereBetween('schedule_date', [$weekStart->toDateString(), $weekEnd->toDateString()])
            ->orderBy('schedule_date')
            ->orderBy('start_time')
            ->get();
        $appointments = $therapist->appointments()
            ->whereDate('appointment_date', $queueDate)
            ->whereIn('appointment_status', ['confirmed', 'arrived', 'in_service', 'service_finished'])
            ->with(['customer', 'service'])
            ->orderBy('appointment_time')
            ->orderBy('id')
            ->get();

        return view('therapist-portal', compact(
            'therapist',
            'today',
            'weekStart',
            'weekEnd',
            'queueDate',
            'defaultScheduleDate',
            'schedules',
            'appointments',
        ));
    }

    public function storeSchedule(Request $request, TherapistScheduleOverlap $scheduleOverlap): RedirectResponse
    {
        $therapist = $this->authenticatedTherapist($request);
        $validated = $request->validate($this->scheduleRules());

        $created = DB::transaction(function () use ($therapist, $validated, $scheduleOverlap): bool {
            $lockedTherapist = Therapist::query()
                ->lockForUpdate()
                ->findOrFail($therapist->getKey());
            abort_unless($lockedTherapist->is_active, 403);

            if ($scheduleOverlap->exists(
                (int) $lockedTherapist->getKey(),
                $validated['schedule_date'],
                $validated['start_time'].':00',
                $validated['end_time'].':00',
            )) {
                return false;
            }

            $lockedTherapist->schedules()->create([
                'schedule_date' => $validated['schedule_date'],
                'start_time' => $validated['start_time'].':00',
                'end_time' => $validated['end_time'].':00',
            ]);

            return true;
        });

        if (! $created) {
            return back()->withInput()->with('error', 'This overlaps another duty shift.');
        }

        return back()->with('success', 'Duty shift added successfully.');
    }

    public function updateSchedule(
        Request $request,
        TherapistSchedule $schedule,
        TherapistScheduleOverlap $scheduleOverlap,
    ): RedirectResponse {
        $therapist = $this->authenticatedTherapist($request);
        abort_unless((int) $schedule->therapist_id === (int) $therapist->getKey(), 403);
        $validated = $request->validate($this->scheduleRules());

        $updated = DB::transaction(function () use ($therapist, $schedule, $validated, $scheduleOverlap): bool {
            $lockedSchedule = TherapistSchedule::query()
                ->lockForUpdate()
                ->findOrFail($schedule->getKey());
            abort_unless((int) $lockedSchedule->therapist_id === (int) $therapist->getKey(), 403);

            $lockedTherapist = Therapist::query()
                ->lockForUpdate()
                ->findOrFail($therapist->getKey());
            abort_unless($lockedTherapist->is_active, 403);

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

    public function destroySchedule(Request $request, TherapistSchedule $schedule): RedirectResponse
    {
        $therapist = $this->authenticatedTherapist($request);
        abort_unless((int) $schedule->therapist_id === (int) $therapist->getKey(), 403);
        $today = Carbon::now('Asia/Manila')->toDateString();

        $deleted = DB::transaction(function () use ($therapist, $schedule, $today): bool {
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

            $lockedSchedule->delete();

            return true;
        });

        if (! $deleted) {
            return back()->with('error', 'Past duty shifts cannot be removed.');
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
