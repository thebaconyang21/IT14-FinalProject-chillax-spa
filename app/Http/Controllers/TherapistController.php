<?php

namespace App\Http\Controllers;

use App\Http\Requests\Therapists\StoreTherapistRequest;
use App\Http\Requests\Therapists\UpdateTherapistRequest;
use App\Models\Commission;
use App\Models\ShiftType;
use App\Models\Therapist;
use App\Models\TherapistSchedule;
use App\Models\TherapistScheduleRequest;
use App\Models\Transaction;
use App\Models\TransactionDetail;
use App\Services\TherapistScheduleBookingGuard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class TherapistController extends Controller
{
    public function index(Request $request, TherapistScheduleBookingGuard $bookingGuard): View
    {
        $validated = $request->validate([
            'week_start' => ['sometimes', 'required', 'date_format:Y-m-d'],
        ]);
        $search = $request->query('search');
        $search = is_string($search) ? trim($search) : '';
        $weekStart = isset($validated['week_start'])
            ? Carbon::createFromFormat('Y-m-d', $validated['week_start'])->startOfWeek(Carbon::MONDAY)
            : Carbon::now()->startOfWeek(Carbon::MONDAY);
        $weekEnd = $weekStart->copy()->addDays(6)->endOfDay();
        $transactionDateRange = [$weekStart->copy()->startOfDay(), $weekEnd];
        $commissionDateRange = [$weekStart->toDateString(), $weekEnd->toDateString()];

        $completedServiceConstraint = static function (Builder $query) use ($transactionDateRange): void {
            $query->whereHas('transaction', static function (Builder $transactionQuery) use ($transactionDateRange): void {
                $transactionQuery->where('payment_status', 'paid')
                    ->whereBetween('transaction_date', $transactionDateRange);
            });
        };
        $commissionConstraint = static fn (Builder $query): Builder => $query->whereBetween('commission_date', $commissionDateRange);

        $therapists = Therapist::query()
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where('therapist_name', 'like', '%'.$search.'%');
            })
            ->withCount(['transactionDetails as completed_services' => $completedServiceConstraint])
            ->withSum(['transactionDetails as total_sales' => $completedServiceConstraint], 'subtotal')
            ->withSum(['commissions as commission' => $commissionConstraint], 'commission_amount')
            ->orderBy('therapist_name')
            ->get();

        $totalTherapists = Therapist::query()->count();
        $availableTherapists = Therapist::query()->active()->where('availability_status', 'available')->count();
        $totalCommission = Commission::query()
            ->whereBetween('commission_date', $commissionDateRange)
            ->sum('commission_amount');
        $scheduleRequests = TherapistScheduleRequest::query()
            ->with('therapist:id,therapist_name')
            ->where('status', 'pending')
            ->orderBy('requested_date')
            ->orderBy('id')
            ->get();
        $scheduleConflicts = collect();
        TherapistSchedule::query()
            ->with(['therapist', 'availability', 'therapist.recurringAvailabilities'])
            ->whereDate('schedule_date', '>=', Carbon::now('Asia/Manila')->toDateString())
            ->orderBy('schedule_date')
            ->orderBy('start_time')
            ->get()
            ->each(function (TherapistSchedule $schedule) use ($bookingGuard, $scheduleConflicts): void {
                $replacement = [
                    'therapist_id' => (int) $schedule->therapist_id,
                    'schedule_date' => $schedule->schedule_date,
                    'start_time' => $schedule->start_time,
                    'end_time' => $schedule->end_time,
                ];
                foreach ($bookingGuard->conflictingAppointments($schedule, $replacement) as $appointment) {
                    $scheduleConflicts->push([
                        'schedule' => $schedule,
                        'appointment' => $appointment,
                    ]);
                }
            });
        $shiftTypes = ShiftType::query()->orderBy('start_time')->get();
        if ($shiftTypes->isEmpty()) {
            $shiftTypes = collect(config('therapist.shifts', []))
                ->map(fn (array $shift, string $code): object => (object) [
                    'code' => $code,
                    'label' => $shift['label'],
                    'start_time' => $shift['start_time'],
                    'end_time' => $shift['end_time'],
                ]);
        }

        return view('therapists', compact(
            'therapists',
            'search',
            'weekStart',
            'weekEnd',
            'totalTherapists',
            'availableTherapists',
            'totalCommission',
            'scheduleRequests',
            'scheduleConflicts',
            'shiftTypes',
        ));
    }

    public function store(StoreTherapistRequest $request): RedirectResponse
    {
        Therapist::create($request->validated());

        return redirect()->route('therapists')->with('success', 'Therapist added successfully.');
    }

    public function update(UpdateTherapistRequest $request, Therapist $therapist): RedirectResponse
    {
        $therapist->update($request->validated());

        return redirect()->route('therapists')->with('success', 'Therapist updated successfully.');
    }

    public function toggle(Therapist $therapist): RedirectResponse
    {
        $isActive = ! $therapist->is_active;
        $therapist->update(['is_active' => $isActive]);

        return redirect()->route('therapists')
            ->with('success', $isActive ? 'Therapist activated successfully.' : 'Therapist deactivated successfully.');
    }

    public function destroy(Therapist $therapist): RedirectResponse
    {
        $therapist->update(['is_active' => false]);

        return redirect()->route('therapists')->with('success', 'Therapist deactivated successfully.');
    }

    public function show(Therapist $therapist): JsonResponse
    {
        $therapist->load([
            'schedules' => static function (HasMany $query): void {
                $query->whereDate('schedule_date', '>=', now()->toDateString())
                    ->orderBy('schedule_date')
                    ->orderBy('start_time');
            },
            'transactionDetails' => static function (HasMany $query): void {
                $query->whereHas('transaction', static function (Builder $transactionQuery): void {
                    $transactionQuery->where('payment_status', 'paid');
                });
                $query->with([
                    'transaction:id,customer_id,transaction_date',
                    'transaction.customer:id,customer_name',
                    'service:id,service_name',
                    'commission:id,transaction_detail_id,commission_amount',
                ]);
                $query->orderByDesc(
                    Transaction::query()
                        ->select('transaction_date')
                        ->whereColumn('transactions.id', 'transaction_details.transaction_id')
                );
                $query->limit(10);
            },
        ]);

        return response()->json([
            'therapist' => [
                'id' => $therapist->id,
                'therapist_name' => $therapist->therapist_name,
                'contact_number' => $therapist->contact_number,
                'availability_status' => $therapist->availability_status,
            ],
            'schedules' => $therapist->schedules->map(
                function (TherapistSchedule $schedule): array {
                    $shift = $schedule->shift_type !== null
                        ? config("therapist.shifts.{$schedule->shift_type}")
                        : null;

                    return [
                        'id' => $schedule->id,
                        'schedule_date' => $schedule->schedule_date,
                        'date' => Carbon::parse($schedule->schedule_date)->format('M j, Y'),
                        'shift_type' => $schedule->shift_type,
                        'shift_label' => is_array($shift) ? $shift['label'] : 'Custom hours',
                        'start_time' => $schedule->start_time,
                        'start_label' => Carbon::parse($schedule->start_time)->format('g:i A'),
                        'end_time' => $schedule->end_time,
                        'is_published' => $schedule->published_at !== null,
                        'is_published' => $schedule->published_at !== null,
                        'published_at' => $schedule->published_at?->toIso8601String(),
                        'end_label' => Carbon::parse($schedule->end_time)->format('g:i A'),
                    ];
                }
            )->values(),
            'completed_services' => $therapist->transactionDetails->map(
                fn (TransactionDetail $detail): array => [
                    'date' => Carbon::parse($detail->transaction->transaction_date)->format('M j, Y'),
                    'service_name' => $detail->service_name_snapshot ?? $detail->service->service_name,
                    'customer_name' => $detail->transaction->customer->customer_name,
                    'subtotal' => $detail->subtotal,
                    'commission' => $detail->commission?->commission_amount,
                ]
            )->values(),
        ]);
    }
}
