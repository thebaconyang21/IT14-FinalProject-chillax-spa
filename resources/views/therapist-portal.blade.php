@extends('layouts.app')

@section('title', 'Therapist Portal')
@section('breadcrumb', 'My Portal / Schedule')

@section('content')
    @if (session('success'))
        <div class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200" role="status">
            {{ session('success') }}
        </div>
    @endif
    @if (session('error'))
        <div class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200" role="alert">
            {{ session('error') }}
        </div>
    @endif
    @if ($errors->any())
        <div class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200" role="alert">
            <p class="font-semibold">Please correct the following:</p>
            <ul class="mt-1 list-inside list-disc">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @php
        $isOffDuty = $currentStatus === 'off_duty';
        $isInService = $currentStatus === 'in_service';
        $statusLabels = [
            'available' => 'Available',
            'in_service' => 'In Service',
            'off_duty' => 'Off Duty',
            'day_off' => 'Day Off',
            'unavailable' => 'Unavailable',
        ];
        $statusStyles = [
            'available' => 'text-emerald-700 dark:text-emerald-300',
            'in_service' => 'text-blue-700 dark:text-blue-300',
            'off_duty' => 'text-amber-700 dark:text-amber-300',
            'day_off' => 'text-ink/55 dark:text-slate-400',
            'unavailable' => 'text-red-700 dark:text-red-300',
        ];
        $weekdayNames = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];
        $hasAssignedShifts = $schedules->contains(fn ($schedule) => $schedule->shift_type !== null);
    @endphp

    <header class="mb-6">
        <h1 class="font-display text-5xl leading-tight text-maroon dark:text-gold sm:text-6xl">Therapist Portal</h1>
        <p class="mt-1 text-sm text-ink/65 dark:text-slate-300">{{ $therapist->therapist_name }} · Manage your duty shifts and assigned sessions.</p>
    </header>

    <section class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="My therapist dashboard">
        <article class="rounded-xl border border-maroon/10 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-900">
            <h2 class="text-xs font-semibold uppercase tracking-wide text-ink/55 dark:text-slate-400">Today&apos;s shift</h2>
            @forelse ($todaySchedules as $todaySchedule)
                <p class="mt-2 text-sm font-semibold text-ink dark:text-white">{{ $todaySchedule->shiftType?->label ?? 'Custom shift' }}</p>
                <p class="mt-1 text-xs text-ink/65 dark:text-slate-300">{{ \Illuminate\Support\Carbon::parse($todaySchedule->effective_start_time)->format('g:i A') }}–{{ \Illuminate\Support\Carbon::parse($todaySchedule->effective_end_time)->format('g:i A') }}</p>
            @empty
                <p class="mt-2 text-sm font-semibold text-ink dark:text-white">No shift assigned</p>
            @endforelse
        </article>
        <article class="rounded-xl border border-maroon/10 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-900">
            <h2 class="text-xs font-semibold uppercase tracking-wide text-ink/55 dark:text-slate-400">Current status</h2>
            <p class="mt-2 text-lg font-semibold {{ $statusStyles[$currentStatus] }}">{{ $statusLabels[$currentStatus] }}</p>
            <p class="mt-1 text-xs text-ink/55 dark:text-slate-400">Based on your duty status and today&apos;s availability.</p>
        </article>
        <article class="rounded-xl border border-maroon/10 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-900">
            <h2 class="text-xs font-semibold uppercase tracking-wide text-ink/55 dark:text-slate-400">Next appointment</h2>
            @if ($upcomingAppointments->isNotEmpty())
                @php
                    $nextAppointment = $upcomingAppointments->first();
                @endphp
                <p class="mt-2 truncate text-sm font-semibold text-ink dark:text-white">{{ $nextAppointment->customer->customer_name }}</p>
                <p class="mt-1 text-xs text-ink/65 dark:text-slate-300">{{ \Illuminate\Support\Carbon::parse($nextAppointment->appointment_date)->format('M j') }} · {{ \Illuminate\Support\Carbon::parse($nextAppointment->appointment_time)->format('g:i A') }} · {{ $nextAppointment->service->service_name }}</p>
            @else
                <p class="mt-2 text-sm font-semibold text-ink dark:text-white">No upcoming appointments</p>
            @endif
        </article>
        <article class="rounded-xl border border-maroon/10 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-900">
            <h2 class="text-xs font-semibold uppercase tracking-wide text-ink/55 dark:text-slate-400">My requests</h2>
            <p class="mt-2 text-lg font-semibold text-ink dark:text-white">{{ $requestSummary->get('pending', 0) }} pending</p>
            <p class="mt-1 text-xs text-ink/65 dark:text-slate-300">{{ $requestSummary->get('approved', 0) }} approved · {{ $requestSummary->get('rejected', 0) }} rejected · {{ $requestSummary->get('cancelled', 0) }} cancelled</p>
        </article>
        <a href="{{ route('therapist.portal', ['view' => 'week', 'date' => $today]) }}" class="flex min-h-11 items-center justify-center rounded-lg border border-maroon/15 bg-cream/50 px-4 py-2 text-sm font-semibold text-maroon hover:bg-gold/15 dark:border-slate-600 dark:bg-slate-800 dark:text-gold dark:hover:bg-slate-700 sm:col-span-2 xl:col-span-4">View weekly overview</a>
    </section>

    <section class="mb-6 flex flex-wrap items-center justify-between gap-4 rounded-xl border border-maroon/10 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-900" aria-labelledby="duty-status-heading">
        <div>
            <h2 id="duty-status-heading" class="font-semibold text-ink dark:text-white">Duty Status</h2>
            <p class="mt-1 text-sm text-ink/60 dark:text-slate-300">
                Current status:
                <span class="font-semibold {{ $statusStyles[$currentStatus] }}">
                    {{ $statusLabels[$currentStatus] }}
                </span>
            </p>
            @if ($isInService)
                <p class="mt-1 text-xs text-ink/55 dark:text-slate-400">Finish your active session before changing duty status.</p>
            @endif
        </div>
        @if ($hasTodaySchedule)
            <form method="POST" action="{{ route('therapist.portal.availability') }}">
                @csrf
                @method('PATCH')
                <input type="hidden" name="availability_status" value="{{ $isOffDuty ? 'available' : 'off_duty' }}">
                <button type="submit" @disabled($isInService) class="rounded-lg px-4 py-2.5 text-sm font-semibold transition {{ $isOffDuty ? 'bg-emerald-700 text-white hover:bg-emerald-800' : 'bg-amber-600 text-white hover:bg-amber-700' }} disabled:cursor-not-allowed disabled:opacity-50">
                    {{ $isOffDuty ? 'Return to Available' : 'Go Off Duty' }}
                </button>
            </form>
        @endif
    </section>

    <section class="mb-6 overflow-hidden rounded-xl border border-maroon/10 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900" aria-labelledby="therapist-schedule-heading">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-maroon/10 px-5 py-4 dark:border-slate-700">
            <div>
                <h2 id="therapist-schedule-heading" class="text-base font-semibold text-ink dark:text-white">{{ $view === 'week' ? 'My Weekly Duty Schedule' : ($view === 'day' ? 'My Daily Schedule' : 'My Monthly Schedule') }}</h2>
                <p class="mt-1 text-xs text-ink/55 dark:text-slate-400">{{ $periodLabel }} · Your assigned shift is managed by the administrator.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('therapist.portal', ['view' => $view, 'date' => $previousDate]) }}" class="rounded-lg border border-maroon/15 px-3 py-2 text-sm font-semibold text-ink hover:bg-cream dark:border-slate-600 dark:text-white dark:hover:bg-slate-800" aria-label="Previous {{ $view }}">Previous</a>
                <a href="{{ route('therapist.portal', ['view' => $view, 'date' => $nextDate]) }}" class="rounded-lg border border-maroon/15 px-3 py-2 text-sm font-semibold text-ink hover:bg-cream dark:border-slate-600 dark:text-white dark:hover:bg-slate-800" aria-label="Next {{ $view }}">Next</a>
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-maroon/10 px-5 py-3 dark:border-slate-700">
            <nav class="flex gap-2" aria-label="Calendar view">
                @foreach (['day' => 'Day', 'week' => 'Week', 'month' => 'Month'] as $viewOption => $viewLabel)
                    <a href="{{ route('therapist.portal', ['view' => $viewOption, 'date' => $queueDate]) }}" @class([
                        'rounded-lg px-3 py-2 text-sm font-semibold',
                        'bg-maroon text-white' => $view === $viewOption,
                        'border border-maroon/15 text-ink hover:bg-cream dark:border-slate-600 dark:text-white dark:hover:bg-slate-800' => $view !== $viewOption,
                    ]) @if ($view === $viewOption) aria-current="page" @endif>{{ $viewLabel }}</a>
                @endforeach
            </nav>
            <a href="{{ route('therapist.portal', ['view' => 'day', 'date' => $today]) }}" class="text-sm font-semibold text-maroon hover:underline dark:text-gold">Today</a>
        </div>

        @if ($hasAssignedShifts)
            <div class="border-b border-maroon/10 bg-cream/40 px-5 py-3 text-sm text-ink/65 dark:bg-slate-800/60 dark:text-slate-300">
                Contact your administrator to request a change to an assigned shift.
            </div>
        @else
            <form method="POST" action="{{ route('therapist.portal.schedules.store') }}" class="grid gap-3 border-b border-maroon/10 bg-cream/40 p-5 sm:grid-cols-2 lg:grid-cols-[1.2fr_1fr_1fr_auto] dark:border-slate-700 dark:bg-slate-800/60">
                @csrf
                <div>
                    <label for="schedule-date" class="mb-1 block text-xs font-semibold text-ink/70 dark:text-slate-300">Shift date</label>
                    <input id="schedule-date" name="schedule_date" type="date" min="{{ $today }}" value="{{ old('schedule_date', $defaultScheduleDate) }}" required class="h-10 w-full rounded-lg border border-maroon/15 bg-white px-3 text-sm text-ink dark:border-slate-600 dark:bg-slate-900 dark:text-white">
                </div>
                <div>
                    <label for="schedule-start" class="mb-1 block text-xs font-semibold text-ink/70 dark:text-slate-300">Start time</label>
                    <input id="schedule-start" name="start_time" type="time" value="{{ old('start_time', '10:00') }}" required class="h-10 w-full rounded-lg border border-maroon/15 bg-white px-3 text-sm text-ink dark:border-slate-600 dark:bg-slate-900 dark:text-white">
                </div>
                <div>
                    <label for="schedule-end" class="mb-1 block text-xs font-semibold text-ink/70 dark:text-slate-300">End time</label>
                    <input id="schedule-end" name="end_time" type="time" value="{{ old('end_time', '18:00') }}" required class="h-10 w-full rounded-lg border border-maroon/15 bg-white px-3 text-sm text-ink dark:border-slate-600 dark:bg-slate-900 dark:text-white">
                </div>
                <div class="flex items-end">
                    <button type="submit" class="h-10 w-full rounded-lg bg-maroon px-4 text-sm font-semibold text-white transition hover:bg-maroon/90">Add Duty Shift</button>
                </div>
            </form>
        @endif

        @if ($view === 'month')
            <div class="grid grid-cols-7 border-b border-maroon/10 bg-cream/75 text-center text-xs font-semibold text-ink/70 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300">
                @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $weekday)
                    <div class="px-1 py-3 sm:px-3">{{ $weekday }}</div>
                @endforeach
            </div>
            <div class="grid grid-cols-7">
                @foreach ($calendarDays as $day)
                    @php
                        $dateKey = $day->toDateString();
                        $daySchedules = $schedules->filter(fn ($schedule) => \Illuminate\Support\Carbon::parse($schedule->schedule_date)->toDateString() === $dateKey);
                        $dayAppointments = $appointmentsByDate->get($dateKey, collect());
                        $inCurrentMonth = $day->month === $focusDate->month;
                    @endphp
                    <a href="{{ route('therapist.portal', ['view' => 'day', 'date' => $dateKey]) }}" class="min-h-28 border-b border-r border-maroon/10 p-1.5 transition hover:bg-gold/10 sm:min-h-36 sm:p-3 dark:border-slate-700 {{ $inCurrentMonth ? 'bg-white dark:bg-slate-900' : 'bg-cream/35 text-ink/40 dark:bg-slate-950/50 dark:text-slate-600' }} {{ $dateKey === $today ? 'ring-2 ring-inset ring-gold' : '' }}">
                        <div class="flex items-center justify-between gap-1">
                            <span class="text-xs font-semibold sm:text-sm">{{ $day->day }}</span>
                            @if ($daySchedules->isEmpty())
                                <span class="hidden text-[10px] sm:inline">Day off</span>
                            @endif
                        </div>
                        <div class="mt-1.5 space-y-1">
                            @foreach ($daySchedules->take(2) as $schedule)
                                <div class="truncate rounded bg-emerald-50 px-1.5 py-1 text-[10px] font-medium text-emerald-800 sm:text-xs dark:bg-emerald-950 dark:text-emerald-200">
                                    {{ $schedule->shift_type ? config("therapist.shifts.{$schedule->shift_type}.label") : 'Custom shift' }}
                                    <span class="hidden sm:inline">{{ \Illuminate\Support\Carbon::parse($schedule->effective_start_time)->format('g:i') }}–{{ \Illuminate\Support\Carbon::parse($schedule->effective_end_time)->format('g:i A') }}</span>
                                </div>
                            @endforeach
                            @if ($daySchedules->count() > 2)
                                <div class="text-[10px] text-ink/55">+{{ $daySchedules->count() - 2 }} more shifts</div>
                            @endif
                            @foreach ($dayAppointments->take(2) as $appointment)
                                <div class="truncate rounded bg-blue-50 px-1.5 py-1 text-[10px] font-medium text-blue-800 sm:text-xs dark:bg-blue-950 dark:text-blue-200">
                                    {{ \Illuminate\Support\Carbon::parse($appointment->calendar_start_time)->format('g:i') }}–{{ \Illuminate\Support\Carbon::parse($appointment->calendar_end_time)->format('g:i A') }} · {{ $appointment->service->service_name }}
                                </div>
                            @endforeach
                            @if ($dayAppointments->count() > 2)
                                <div class="text-[10px] text-ink/55">+{{ $dayAppointments->count() - 2 }} appointments</div>
                            @endif
                        </div>
                    </a>
                @endforeach
            </div>
        @else
        <div class="border-b border-maroon/10 bg-cream/25 p-4 dark:border-slate-700 dark:bg-slate-800/30">
            @if ($view === 'week')
                <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-7">
                    @foreach ($calendarDays as $day)
                        @php
                            $dateKey = $day->toDateString();
                            $daySchedules = $schedules->filter(fn ($schedule) => \Illuminate\Support\Carbon::parse($schedule->schedule_date)->toDateString() === $dateKey);
                            $dayAppointments = $appointmentsByDate->get($dateKey, collect());
                        @endphp
                        <section class="min-h-28 rounded-lg border border-maroon/10 bg-white p-2.5 dark:border-slate-700 dark:bg-slate-900" aria-label="{{ $day->format('l, F j') }}">
                            <h3 class="text-xs font-semibold text-ink dark:text-white">{{ $day->format('D, M j') }}</h3>
                            @foreach ($daySchedules as $schedule)
                                <p class="mt-2 rounded bg-emerald-50 px-2 py-1 text-[11px] text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">
                                    Shift · {{ \Illuminate\Support\Carbon::parse($schedule->effective_start_time)->format('g:i') }}–{{ \Illuminate\Support\Carbon::parse($schedule->effective_end_time)->format('g:i A') }}
                                </p>
                            @endforeach
                            @foreach ($dayAppointments as $appointment)
                                <p class="mt-2 rounded bg-blue-50 px-2 py-1 text-[11px] text-blue-800 dark:bg-blue-950 dark:text-blue-200">
                                    {{ \Illuminate\Support\Carbon::parse($appointment->calendar_start_time)->format('g:i') }}–{{ \Illuminate\Support\Carbon::parse($appointment->calendar_end_time)->format('g:i A') }} · {{ $appointment->service->service_name }}
                                </p>
                            @endforeach
                            @if ($daySchedules->isEmpty() && $dayAppointments->isEmpty())
                                <p class="mt-2 text-[11px] text-ink/45 dark:text-slate-500">No shift or appointment</p>
                            @endif
                        </section>
                    @endforeach
                </div>
            @else
                @php($dayAppointments = $appointmentsByDate->get($queueDate, collect()))
                <h3 class="text-sm font-semibold text-ink dark:text-white">Appointments · {{ $focusDate->format('M j, Y') }}</h3>
                <div class="mt-2 space-y-2">
                    @forelse ($dayAppointments as $appointment)
                        <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-blue-200 bg-blue-50 px-3 py-2 text-xs text-blue-900 dark:border-blue-900 dark:bg-blue-950 dark:text-blue-200">
                            <span class="font-semibold">{{ \Illuminate\Support\Carbon::parse($appointment->calendar_start_time)->format('g:i A') }}–{{ \Illuminate\Support\Carbon::parse($appointment->calendar_end_time)->format('g:i A') }} · {{ $appointment->service->service_name }}</span>
                            <span>{{ $appointment->customer->customer_name }} · {{ str($appointment->appointment_status)->replace('_', ' ')->title() }}</span>
                        </div>
                    @empty
                        <p class="text-xs text-ink/50 dark:text-slate-400">No appointments for this day.</p>
                    @endforelse
                </div>
            @endif
        </div>
        <div class="border-b border-maroon/10 px-5 py-3 dark:border-slate-700">
            <h3 class="text-sm font-semibold text-ink dark:text-white">Shift details and availability</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[720px] text-left text-sm">
                <thead class="bg-cream/75 text-xs text-ink/70 dark:bg-slate-800 dark:text-slate-300">
                    <tr>
                        <th scope="col" class="px-5 py-3.5 font-semibold">Date</th>
                        <th scope="col" class="px-5 py-3.5 font-semibold">Assigned Shift</th>
                        <th scope="col" class="px-5 py-3.5 font-semibold">Bookable Hours</th>
                        <th scope="col" class="px-5 py-3.5 text-right font-semibold">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-maroon/5 dark:divide-slate-700">
                    @forelse ($schedules as $schedule)
                        <tr>
                            <td class="whitespace-nowrap px-5 py-4 font-medium text-ink dark:text-white">{{ \Illuminate\Support\Carbon::parse($schedule->schedule_date)->format('l, M j, Y') }}</td>
                            <td class="whitespace-nowrap px-5 py-4 text-ink/70 dark:text-slate-300">{{ $schedule->shiftType?->label ?? ($schedule->shift_type ? config("therapist.shifts.{$schedule->shift_type}.label") : 'Custom duty') }}</td>
                            <td class="whitespace-nowrap px-5 py-4 text-ink/70 dark:text-slate-300">
                                {{ \Illuminate\Support\Carbon::parse($schedule->effective_start_time)->format('g:i A') }}–{{ \Illuminate\Support\Carbon::parse($schedule->effective_end_time)->format('g:i A') }}
                                @if ($schedule->availability || $recurringAvailabilities->contains('day_of_week', \Illuminate\Support\Carbon::parse($schedule->schedule_date)->isoWeekday()))
                                    <span class="ml-1 text-xs text-emerald-700 dark:text-emerald-300">Adjusted</span>
                                @endif
                            </td>
                            <td class="px-5 py-4">
                                @if ($schedule->schedule_date >= $today && $schedule->shift_type !== null)
                                    <div class="flex items-center justify-end gap-2 whitespace-nowrap">
                                        <details class="relative">
                                            <summary class="cursor-pointer list-none rounded-lg border border-maroon/20 px-3 py-2 text-xs font-semibold text-maroon hover:bg-cream dark:border-slate-600 dark:text-white dark:hover:bg-slate-800">Set Hours</summary>
                                            <form method="POST" action="{{ route('therapist.portal.schedules.availability', $schedule) }}" class="absolute right-0 z-10 mt-2 grid w-64 gap-2 rounded-xl border border-maroon/10 bg-white p-3 text-left shadow-xl dark:border-slate-700 dark:bg-slate-900">
                                                @csrf
                                                @method('PATCH')
                                                <label class="text-xs font-semibold text-ink/70 dark:text-slate-300">Available from<input name="start_time" type="time" min="{{ substr($schedule->start_time, 0, 5) }}" max="{{ substr($schedule->end_time, 0, 5) }}" value="{{ substr($schedule->effective_start_time, 0, 5) }}" required class="mt-1 h-9 w-full rounded border border-maroon/15 bg-white px-2 text-sm text-ink dark:border-slate-600 dark:bg-slate-800 dark:text-white"></label>
                                                <label class="text-xs font-semibold text-ink/70 dark:text-slate-300">Available until<input name="end_time" type="time" min="{{ substr($schedule->start_time, 0, 5) }}" max="{{ substr($schedule->end_time, 0, 5) }}" value="{{ substr($schedule->effective_end_time, 0, 5) }}" required class="mt-1 h-9 w-full rounded border border-maroon/15 bg-white px-2 text-sm text-ink dark:border-slate-600 dark:bg-slate-800 dark:text-white"></label>
                                                <button type="submit" class="rounded-lg bg-gold px-3 py-2 text-xs font-semibold text-maroon">Publish Hours</button>
                                            </form>
                                        </details>
                                        @if ($schedule->availability)
                                            <form method="POST" action="{{ route('therapist.portal.schedules.availability.reset', $schedule) }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="rounded-lg border border-maroon/20 px-3 py-2 text-xs font-semibold text-maroon hover:bg-cream dark:border-slate-600 dark:text-white dark:hover:bg-slate-800">Reset</button>
                                            </form>
                                        @endif
                                    </div>
                                @elseif ($schedule->schedule_date >= $today && $schedule->shift_type === null)
                                    <div class="flex items-center justify-end gap-2 whitespace-nowrap">
                                        <details class="relative">
                                            <summary class="cursor-pointer list-none rounded-lg border border-maroon/20 px-3 py-2 text-xs font-semibold text-maroon hover:bg-cream dark:border-slate-600 dark:text-white dark:hover:bg-slate-800">Edit Shift</summary>
                                            <form method="POST" action="{{ route('therapist.portal.schedules.update', $schedule) }}" class="absolute right-0 z-10 mt-2 grid w-64 gap-2 rounded-xl border border-maroon/10 bg-white p-3 text-left shadow-xl dark:border-slate-700 dark:bg-slate-900">
                                                @csrf
                                                @method('PUT')
                                                <label class="text-xs font-semibold text-ink/70 dark:text-slate-300">Shift date<input name="schedule_date" type="date" min="{{ $today }}" value="{{ $schedule->schedule_date }}" required class="mt-1 h-9 w-full rounded border border-maroon/15 bg-white px-2 text-sm text-ink dark:border-slate-600 dark:bg-slate-800 dark:text-white"></label>
                                                <label class="text-xs font-semibold text-ink/70 dark:text-slate-300">Start time<input name="start_time" type="time" value="{{ substr($schedule->start_time, 0, 5) }}" required class="mt-1 h-9 w-full rounded border border-maroon/15 bg-white px-2 text-sm text-ink dark:border-slate-600 dark:bg-slate-800 dark:text-white"></label>
                                                <label class="text-xs font-semibold text-ink/70 dark:text-slate-300">End time<input name="end_time" type="time" value="{{ substr($schedule->end_time, 0, 5) }}" required class="mt-1 h-9 w-full rounded border border-maroon/15 bg-white px-2 text-sm text-ink dark:border-slate-600 dark:bg-slate-800 dark:text-white"></label>
                                                <button type="submit" class="rounded-lg bg-gold px-3 py-2 text-xs font-semibold text-maroon">Save Shift</button>
                                            </form>
                                        </details>
                                        <form method="POST" action="{{ route('therapist.portal.schedules.destroy', $schedule) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="rounded-lg border border-red-200 px-3 py-2 text-xs font-semibold text-red-700 hover:bg-red-50 dark:border-red-900 dark:text-red-300 dark:hover:bg-red-950">Remove Shift</button>
                                        </form>
                                    </div>
                                @elseif ($schedule->schedule_date >= $today)
                                    <span class="text-xs text-ink/45 dark:text-slate-500">Assigned shift · administrator managed</span>
                                @else
                                    <span class="text-xs text-ink/45 dark:text-slate-500">Past shift</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-5 py-8 text-center text-sm text-ink/55 dark:text-slate-400">No duty shifts are scheduled for this week.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @endif
    </section>

    <section class="mb-6 overflow-hidden rounded-xl border border-maroon/10 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900" aria-labelledby="recurring-availability-heading">
        <div class="border-b border-maroon/10 px-5 py-4 dark:border-slate-700">
            <h2 id="recurring-availability-heading" class="text-base font-semibold text-ink dark:text-white">Weekly Availability</h2>
            <p class="mt-1 text-xs text-ink/55 dark:text-slate-400">Set one repeating availability window per weekday. Dated hours take precedence over these weekly hours.</p>
        </div>
        <form method="POST" action="{{ route('therapist.portal.recurring-availability.store') }}" class="grid gap-3 border-b border-maroon/10 bg-cream/40 p-5 sm:grid-cols-2 lg:grid-cols-4 dark:border-slate-700 dark:bg-slate-800/60">
            @csrf
            <label class="text-xs font-semibold text-ink/70 dark:text-slate-300">Weekday
                <select name="day_of_week" required class="mt-1 h-10 w-full rounded-lg border border-maroon/15 bg-white px-3 text-sm text-ink dark:border-slate-600 dark:bg-slate-900 dark:text-white">
                    @foreach ($weekdayNames as $weekdayNumber => $weekdayName)
                        <option value="{{ $weekdayNumber }}" @selected((string) old('day_of_week') === (string) $weekdayNumber)>{{ $weekdayName }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-xs font-semibold text-ink/70 dark:text-slate-300">Available from
                <input name="start_time" type="time" value="{{ old('start_time') }}" required class="mt-1 h-10 w-full rounded-lg border border-maroon/15 bg-white px-3 text-sm text-ink dark:border-slate-600 dark:bg-slate-900 dark:text-white">
            </label>
            <label class="text-xs font-semibold text-ink/70 dark:text-slate-300">Available until
                <input name="end_time" type="time" value="{{ old('end_time') }}" required class="mt-1 h-10 w-full rounded-lg border border-maroon/15 bg-white px-3 text-sm text-ink dark:border-slate-600 dark:bg-slate-900 dark:text-white">
            </label>
            <div class="flex items-end"><button type="submit" class="h-10 w-full rounded-lg bg-maroon px-4 text-sm font-semibold text-white hover:bg-maroon/90">Save Weekly Hours</button></div>
        </form>
        <div class="divide-y divide-maroon/5 dark:divide-slate-700">
            @forelse ($recurringAvailabilities as $recurringAvailability)
                <div class="flex items-center justify-between gap-3 px-5 py-3">
                    <p class="text-sm font-medium text-ink dark:text-white">{{ $weekdayNames[$recurringAvailability->day_of_week] }} · {{ \Illuminate\Support\Carbon::parse($recurringAvailability->start_time)->format('g:i A') }}–{{ \Illuminate\Support\Carbon::parse($recurringAvailability->end_time)->format('g:i A') }}</p>
                    <form method="POST" action="{{ route('therapist.portal.recurring-availability.destroy', $recurringAvailability) }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="rounded-lg border border-red-200 px-3 py-1.5 text-xs font-semibold text-red-700 hover:bg-red-50 dark:border-red-900 dark:text-red-300 dark:hover:bg-red-950">Remove</button>
                    </form>
                </div>
            @empty
                <p class="px-5 py-5 text-sm text-ink/55 dark:text-slate-400">No recurring weekly hours are set.</p>
            @endforelse
        </div>
    </section>

    <section class="mb-6 overflow-hidden rounded-xl border border-maroon/10 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900" aria-labelledby="upcoming-appointments-heading">
        <div class="border-b border-maroon/10 px-5 py-4 dark:border-slate-700">
            <h2 id="upcoming-appointments-heading" class="text-base font-semibold text-ink dark:text-white">Upcoming Appointments</h2>
            <p class="mt-1 text-xs text-ink/55 dark:text-slate-400">Your next 30 days of assigned appointments.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[640px] text-left text-sm">
                <thead class="bg-cream/75 text-xs text-ink/70 dark:bg-slate-800 dark:text-slate-300">
                    <tr>
                        <th scope="col" class="px-5 py-3.5 font-semibold">Date and Time</th>
                        <th scope="col" class="px-5 py-3.5 font-semibold">Customer</th>
                        <th scope="col" class="px-5 py-3.5 font-semibold">Service</th>
                        <th scope="col" class="px-5 py-3.5 font-semibold">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-maroon/5 dark:divide-slate-700">
                    @forelse ($upcomingAppointments as $upcomingAppointment)
                        <tr>
                            <td class="whitespace-nowrap px-5 py-4 text-ink/70 dark:text-slate-300">{{ \Illuminate\Support\Carbon::parse($upcomingAppointment->appointment_date)->format('M j, Y') }} · {{ \Illuminate\Support\Carbon::parse($upcomingAppointment->appointment_time)->format('g:i A') }}</td>
                            <td class="px-5 py-4 font-medium text-ink dark:text-white">{{ $upcomingAppointment->customer->customer_name }}</td>
                            <td class="px-5 py-4 text-ink/70 dark:text-slate-300">{{ $upcomingAppointment->service->service_name }}</td>
                            <td class="px-5 py-4"><span class="appointment-status appointment-status--{{ $upcomingAppointment->appointment_status }} rounded-full px-2.5 py-1 text-xs font-semibold">{{ str($upcomingAppointment->appointment_status)->replace('_', ' ')->title() }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-5 py-8 text-center text-sm text-ink/55 dark:text-slate-400">No upcoming appointments in the next 30 days.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="mb-6 overflow-hidden rounded-xl border border-maroon/10 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900" aria-labelledby="schedule-request-heading">
        <div class="border-b border-maroon/10 px-5 py-4 dark:border-slate-700">
            <h2 id="schedule-request-heading" class="text-base font-semibold text-ink dark:text-white">Schedule Change Requests</h2>
            <p class="mt-1 text-xs text-ink/55 dark:text-slate-400">Request a day off, shift change, or different available hours. Changes take effect after administrator approval.</p>
        </div>
        <form method="POST" action="{{ route('therapist.portal.schedule-requests.store') }}" class="grid gap-3 border-b border-maroon/10 bg-cream/40 p-5 sm:grid-cols-2 dark:border-slate-700 dark:bg-slate-800/60">
            @csrf
            <label class="text-xs font-semibold text-ink/70 dark:text-slate-300">
                Date
                <input name="requested_date" type="date" min="{{ $today }}" value="{{ old('requested_date', $defaultScheduleDate) }}" required class="mt-1 h-10 w-full rounded-lg border border-maroon/15 bg-white px-3 text-sm text-ink dark:border-slate-600 dark:bg-slate-900 dark:text-white">
            </label>
            <label class="text-xs font-semibold text-ink/70 dark:text-slate-300">
                Request
                <select id="schedule-request-type" name="request_type" required class="mt-1 h-10 w-full rounded-lg border border-maroon/15 bg-white px-3 text-sm text-ink dark:border-slate-600 dark:bg-slate-900 dark:text-white">
                    <option value="day_off" @selected(old('request_type') === 'day_off')>Request a day off</option>
                    <option value="shift_change" @selected(old('request_type') === 'shift_change')>Request a shift change</option>
                    <option value="availability_change" @selected(old('request_type') === 'availability_change')>Request different available hours</option>
                </select>
            </label>
            <label id="requested-shift-field" class="hidden text-xs font-semibold text-ink/70 dark:text-slate-300">
                Requested shift
                <select name="requested_shift" class="mt-1 h-10 w-full rounded-lg border border-maroon/15 bg-white px-3 text-sm text-ink dark:border-slate-600 dark:bg-slate-900 dark:text-white">
                    <option value="afternoon" @selected(old('requested_shift') === 'afternoon')>Afternoon shift</option>
                    <option value="evening" @selected(old('requested_shift') === 'evening')>Evening shift</option>
                </select>
            </label>
            <div id="requested-hours-field" class="hidden grid grid-cols-2 gap-3">
                <label class="text-xs font-semibold text-ink/70 dark:text-slate-300">Available from<input name="requested_start_time" type="time" value="{{ old('requested_start_time') }}" class="mt-1 h-10 w-full rounded-lg border border-maroon/15 bg-white px-3 text-sm text-ink dark:border-slate-600 dark:bg-slate-900 dark:text-white"></label>
                <label class="text-xs font-semibold text-ink/70 dark:text-slate-300">Available until<input name="requested_end_time" type="time" value="{{ old('requested_end_time') }}" class="mt-1 h-10 w-full rounded-lg border border-maroon/15 bg-white px-3 text-sm text-ink dark:border-slate-600 dark:bg-slate-900 dark:text-white"></label>
            </div>
            <label class="text-xs font-semibold text-ink/70 dark:text-slate-300 sm:col-span-2">
                Reason
                <textarea name="reason" rows="2" maxlength="1000" required class="mt-1 w-full rounded-lg border border-maroon/15 bg-white px-3 py-2 text-sm text-ink dark:border-slate-600 dark:bg-slate-900 dark:text-white">{{ old('reason') }}</textarea>
            </label>
            <div class="sm:col-span-2 sm:text-right">
                <button type="submit" class="rounded-lg bg-maroon px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-maroon/90">Send Request</button>
            </div>
        </form>
        <div class="divide-y divide-maroon/5 dark:divide-slate-700">
            @forelse ($scheduleRequests as $scheduleRequest)
                <article class="flex flex-wrap items-start justify-between gap-3 px-5 py-4">
                    <div>
                        <p class="text-sm font-semibold text-ink dark:text-white">
                            {{ $scheduleRequest->request_type === 'day_off' ? 'Day off' : ($scheduleRequest->request_type === 'availability_change' ? 'Availability change' : 'Shift change') }} · {{ $scheduleRequest->requested_date->format('M j, Y') }}
                            @if ($scheduleRequest->requested_shift)
                                · {{ config("therapist.shifts.{$scheduleRequest->requested_shift}.label") }}
                            @endif
                            @if ($scheduleRequest->requested_start_time)
                                · {{ \Illuminate\Support\Carbon::parse($scheduleRequest->requested_start_time)->format('g:i A') }}–{{ \Illuminate\Support\Carbon::parse($scheduleRequest->requested_end_time)->format('g:i A') }}
                            @endif
                        </p>
                        <p class="mt-1 text-xs text-ink/60 dark:text-slate-400">{{ $scheduleRequest->reason }}</p>
                        @if ($scheduleRequest->review_note)
                            <p class="mt-1 text-xs text-ink/60 dark:text-slate-400">Administrator note: {{ $scheduleRequest->review_note }}</p>
                        @endif
                        @if ($scheduleRequest->reviewed_at)
                            <p class="mt-1 text-xs text-ink/50 dark:text-slate-500">Reviewed {{ $scheduleRequest->reviewed_at->format('M j, Y g:i A') }}@if ($scheduleRequest->reviewer) by {{ $scheduleRequest->reviewer->name }}@endif</p>
                        @endif
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $scheduleRequest->status === 'approved' ? 'bg-emerald-100 text-emerald-800' : ($scheduleRequest->status === 'rejected' ? 'bg-red-100 text-red-800' : ($scheduleRequest->status === 'pending' ? 'bg-amber-100 text-amber-800' : 'bg-gray-100 text-gray-700')) }}">{{ ucfirst($scheduleRequest->status) }}</span>
                        @if ($scheduleRequest->status === 'pending')
                            <form method="POST" action="{{ route('therapist.portal.schedule-requests.cancel', $scheduleRequest) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="rounded-lg border border-maroon/15 px-3 py-1.5 text-xs font-semibold text-ink hover:bg-cream dark:border-slate-600 dark:text-white dark:hover:bg-slate-800">Cancel</button>
                            </form>
                        @endif
                    </div>
                </article>
            @empty
                <p class="px-5 py-6 text-sm text-ink/55 dark:text-slate-400">No schedule requests yet.</p>
            @endforelse
        </div>
    </section>

    <section class="overflow-hidden rounded-xl border border-maroon/10 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900" aria-labelledby="therapist-sessions-heading">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-maroon/10 px-5 py-4 dark:border-slate-700">
            <div>
                <h2 id="therapist-sessions-heading" class="text-base font-semibold text-ink dark:text-white">My Daily Session Queue</h2>
                <p class="mt-1 text-xs text-ink/55 dark:text-slate-400">Start arrived sessions, finish service, or end a session early.</p>
            </div>
            <form method="GET" action="{{ route('therapist.portal') }}" class="flex items-center gap-2">
                <input type="hidden" name="week_start" value="{{ $weekStart->toDateString() }}">
                <label for="queue-date" class="sr-only">Queue date</label>
                <input id="queue-date" name="date" type="date" value="{{ $queueDate }}" class="h-10 rounded-lg border border-maroon/15 bg-white px-3 text-sm text-ink dark:border-slate-600 dark:bg-slate-800 dark:text-white">
                <button type="submit" class="h-10 rounded-lg border border-maroon/20 px-3 text-sm font-semibold text-maroon hover:bg-cream dark:border-slate-600 dark:text-white dark:hover:bg-slate-800">View Day</button>
            </form>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[980px] text-left text-sm">
                <thead class="bg-cream/75 text-xs text-ink/70 dark:bg-slate-800 dark:text-slate-300">
                    <tr>
                        <th scope="col" class="px-5 py-3.5 font-semibold">Time</th>
                        <th scope="col" class="px-5 py-3.5 font-semibold">Customer</th>
                        <th scope="col" class="px-5 py-3.5 font-semibold">Service</th>
                        <th scope="col" class="px-5 py-3.5 font-semibold">Status</th>
                        <th scope="col" class="px-5 py-3.5 text-right font-semibold">Session Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-maroon/5 dark:divide-slate-700">
                    @forelse ($appointments as $appointment)
                        <tr>
                            <td class="whitespace-nowrap px-5 py-4 text-ink/70 dark:text-slate-300">{{ \Illuminate\Support\Carbon::parse($appointment->appointment_time)->format('g:i A') }}</td>
                            <td class="px-5 py-4 font-medium text-ink dark:text-white">{{ $appointment->customer->customer_name }}</td>
                            <td class="px-5 py-4 text-ink/70 dark:text-slate-300">{{ $appointment->service->service_name }}</td>
                            <td class="px-5 py-4">
                                <span class="appointment-status appointment-status--{{ $appointment->appointment_status }} whitespace-nowrap px-2.5 py-1 text-xs font-semibold">
                                    {{ str($appointment->appointment_status)->replace('_', ' ')->title() }}
                                </span>
                                @if ($appointment->actual_ended_at)
                                    <span class="mt-2 block text-xs font-semibold text-amber-700 dark:text-amber-300">Ended Early{{ $appointment->early_end_reason ? ': '.$appointment->early_end_reason : '' }}</span>
                                @endif
                            </td>
                            <td class="px-5 py-4">
                                <div class="flex flex-wrap items-center justify-end gap-2 whitespace-nowrap">
                                    @if ($appointment->appointment_status === 'arrived')
                                        <form method="POST" action="{{ route('therapist.portal.appointments.status', $appointment) }}">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="status" value="in_service">
                                            <button type="submit" class="rounded-lg bg-gold px-3 py-2 text-xs font-semibold text-maroon transition hover:bg-gold/90">Start Session</button>
                                        </form>
                                    @elseif ($appointment->appointment_status === 'in_service')
                                        <form method="POST" action="{{ route('therapist.portal.appointments.status', $appointment) }}">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="status" value="service_finished">
                                            <button type="submit" class="rounded-lg bg-emerald-700 px-3 py-2 text-xs font-semibold text-white transition hover:bg-emerald-800">Finish Service</button>
                                        </form>
                                    @elseif ($appointment->appointment_status === 'service_finished')
                                        <span class="text-xs font-medium text-ink/55 dark:text-slate-400">Ready for checkout</span>
                                    @else
                                        <span class="text-xs text-ink/50 dark:text-slate-400">Waiting for Reception</span>
                                    @endif

                                    @if (in_array($appointment->appointment_status, ['arrived', 'in_service'], true))
                                        <details class="relative">
                                            <summary class="cursor-pointer list-none rounded-lg border border-amber-300 px-3 py-2 text-xs font-semibold text-amber-800 hover:bg-amber-50 dark:border-amber-800 dark:text-amber-300 dark:hover:bg-amber-950">End Session Early</summary>
                                            <form method="POST" action="{{ route('therapist.portal.appointments.end-early', $appointment) }}" class="absolute right-0 z-10 mt-2 grid w-72 gap-3 rounded-xl border border-maroon/10 bg-white p-4 text-left shadow-xl dark:border-slate-700 dark:bg-slate-900">
                                                @csrf
                                                @method('PATCH')
                                                <label class="text-xs font-semibold text-ink/70 dark:text-slate-300">Reason (optional)<input name="early_end_reason" type="text" maxlength="255" class="mt-1 h-9 w-full rounded-lg border border-maroon/15 bg-white px-2 text-sm text-ink dark:border-slate-600 dark:bg-slate-800 dark:text-white"></label>
                                                <p class="text-xs leading-relaxed text-ink/65 dark:text-slate-300">Full reserved session pricing still applies unless you choose to waive the charge.</p>
                                                <label class="flex items-start gap-2 text-xs text-ink/75 dark:text-slate-300"><input name="waive_charge" type="checkbox" value="1" class="mt-0.5 rounded border-maroon/30 text-maroon focus:ring-gold"><span>Waive charge / Cancel session instead of sending to POS</span></label>
                                                <button type="submit" class="rounded-lg bg-amber-700 px-3 py-2 text-xs font-semibold text-white hover:bg-amber-800">Confirm Early End</button>
                                            </form>
                                        </details>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-5 py-10 text-center text-sm text-ink/55 dark:text-slate-400">No assigned appointments or sessions for {{ \Illuminate\Support\Carbon::parse($queueDate)->format('M j, Y') }}.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
    <section class="mt-6 overflow-hidden rounded-xl border border-maroon/10 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900" aria-labelledby="appointment-history-heading">
        <div class="border-b border-maroon/10 px-5 py-4 dark:border-slate-700">
            <h2 id="appointment-history-heading" class="text-base font-semibold text-ink dark:text-white">Completed Appointment History</h2>
            <p class="mt-1 text-xs text-ink/55 dark:text-slate-400">Your recently completed sessions.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[640px] text-left text-sm">
                <thead class="bg-cream/75 text-xs text-ink/70 dark:bg-slate-800 dark:text-slate-300">
                    <tr>
                        <th scope="col" class="px-5 py-3.5 font-semibold">Date and Time</th>
                        <th scope="col" class="px-5 py-3.5 font-semibold">Customer</th>
                        <th scope="col" class="px-5 py-3.5 font-semibold">Service</th>
                        <th scope="col" class="px-5 py-3.5 font-semibold">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-maroon/5 dark:divide-slate-700">
                    @forelse ($appointmentHistory as $historyAppointment)
                        <tr>
                            <td class="whitespace-nowrap px-5 py-4 text-ink/70 dark:text-slate-300">{{ \Illuminate\Support\Carbon::parse($historyAppointment->appointment_date)->format('M j, Y') }} · {{ \Illuminate\Support\Carbon::parse($historyAppointment->appointment_time)->format('g:i A') }}</td>
                            <td class="px-5 py-4 font-medium text-ink dark:text-white">{{ $historyAppointment->customer->customer_name }}</td>
                            <td class="px-5 py-4 text-ink/70 dark:text-slate-300">{{ $historyAppointment->service->service_name }}</td>
                            <td class="px-5 py-4"><span class="appointment-status appointment-status--{{ $historyAppointment->appointment_status }} rounded-full px-2.5 py-1 text-xs font-semibold">{{ str($historyAppointment->appointment_status)->replace('_', ' ')->title() }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-5 py-8 text-center text-sm text-ink/55 dark:text-slate-400">No completed appointments yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($appointmentHistory->hasPages())
            <div class="border-t border-maroon/10 px-5 py-4 dark:border-slate-700">{{ $appointmentHistory->links() }}</div>
        @endif
    </section>

    <script>
        const requestType = document.getElementById('schedule-request-type');
        const requestedShift = document.getElementById('requested-shift-field');
        const requestedHours = document.getElementById('requested-hours-field');
        const updateRequestedShiftVisibility = () => {
            requestedShift.classList.toggle('hidden', requestType.value !== 'shift_change');
            requestedHours.classList.toggle('hidden', requestType.value !== 'availability_change');
        };
        requestType.addEventListener('change', updateRequestedShiftVisibility);
        updateRequestedShiftVisibility();
    </script>
@endsection
