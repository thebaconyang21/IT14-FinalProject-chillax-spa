<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\TherapistSchedule;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TherapistScheduleCalendarController extends Controller
{
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'view' => ['sometimes', 'required', Rule::in(['day', 'week', 'month'])],
            'date' => ['sometimes', 'required', 'date_format:Y-m-d'],
        ]);
        $today = Carbon::now('Asia/Manila')->toDateString();
        $view = $validated['view'] ?? 'week';
        $focusDate = Carbon::parse($validated['date'] ?? $today, 'Asia/Manila')->startOfDay();
        $weekStart = $focusDate->copy()->startOfWeek(Carbon::MONDAY);
        $weekEnd = $weekStart->copy()->addDays(6);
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
        $periodLabel = match ($view) {
            'day' => $focusDate->format('l, F j, Y'),
            'month' => $focusDate->format('F Y'),
            default => $weekStart->format('M j').' – '.$weekEnd->format('M j, Y'),
        };
        $previousDate = match ($view) {
            'day' => $focusDate->copy()->subDay(),
            'month' => $focusDate->copy()->subMonthNoOverflow(),
            default => $focusDate->copy()->subWeek(),
        };
        $nextDate = match ($view) {
            'day' => $focusDate->copy()->addDay(),
            'month' => $focusDate->copy()->addMonthNoOverflow(),
            default => $focusDate->copy()->addWeek(),
        };

        $events = collect();
        $schedules = TherapistSchedule::query()
            ->with(['therapist', 'shiftType', 'availability'])
            ->whereBetween('schedule_date', [$calendarStart->toDateString(), $calendarEnd->toDateString()])
            ->orderBy('schedule_date')
            ->orderBy('start_time')
            ->get();

        foreach ($schedules as $schedule) {
            $date = Carbon::parse($schedule->schedule_date)->toDateString();
            $events->push([
                'type' => 'shift',
                'date' => $date,
                'start' => Carbon::parse($date.' '.$schedule->start_time, 'Asia/Manila'),
                'end' => Carbon::parse($date.' '.$schedule->end_time, 'Asia/Manila'),
                'therapist' => $schedule->therapist?->therapist_name ?? 'Therapist unavailable',
                'label' => $schedule->shiftType?->label ?? ($schedule->shift_type ? config("therapist.shifts.{$schedule->shift_type}.label") : 'Custom shift'),
                'published' => $schedule->published_at !== null,
            ]);
        }

        $appointments = Appointment::query()
            ->whereBetween('appointment_date', [$calendarStart->toDateString(), $calendarEnd->toDateString()])
            ->where('appointment_status', '!=', 'cancelled')
            ->with(['therapist', 'customer', 'service'])
            ->orderBy('appointment_date')
            ->orderBy('appointment_time')
            ->orderBy('id')
            ->get();

        foreach ($appointments as $appointment) {
            $date = Carbon::parse($appointment->appointment_date)->toDateString();
            $start = Carbon::parse($date.' '.$appointment->appointment_time, 'Asia/Manila');
            $end = $appointment->actual_ended_at?->copy()->timezone('Asia/Manila')
                ?? $start->copy()->addMinutes((int) $appointment->service->duration);
            $events->push([
                'type' => 'appointment',
                'date' => $date,
                'start' => $start,
                'end' => $end,
                'therapist' => $appointment->therapist?->therapist_name ?? 'Therapist unavailable',
                'customer' => $appointment->customer->customer_name,
                'label' => $appointment->service->service_name,
                'status' => $appointment->appointment_status,
            ]);
        }

        /** @var Collection<string, Collection<int, array<string, mixed>>> $eventsByDate */
        $eventsByDate = $events->sortBy(fn (array $event): string => $event['date'].' '.$event['start']->format('H:i:s'))
            ->groupBy('date');
        $calendarDays = [];
        for ($day = $calendarStart->copy(); $day->lte($calendarEnd); $day->addDay()) {
            $calendarDays[] = $day->copy();
        }

        return view('therapist-schedule-calendar', compact(
            'view',
            'focusDate',
            'today',
            'periodLabel',
            'previousDate',
            'nextDate',
            'calendarDays',
            'eventsByDate',
        ));
    }
}
