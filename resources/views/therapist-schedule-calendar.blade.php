@extends('layouts.app')

@section('title', 'Therapist Schedule Calendar')
@section('breadcrumb', 'Therapist Schedule Calendar')

@section('content')
    <header class="mb-6 flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
        <div>
            <h1 class="font-display text-5xl leading-tight text-maroon sm:text-6xl">Schedule Calendar</h1>
            <p class="mt-1 text-sm text-ink/65">View therapist shifts and appointments. Draft shifts are visible only here until published.</p>
        </div>
        <a href="{{ route('therapists') }}" class="inline-flex min-h-10 items-center justify-center rounded-lg border border-maroon/15 px-4 py-2 text-sm font-semibold text-maroon hover:bg-cream">Manage Therapists</a>
    </header>

    <section class="overflow-visible rounded-xl border border-maroon/10 bg-white shadow-sm" aria-labelledby="calendar-heading">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-maroon/10 px-5 py-4">
            <div>
                <h2 id="calendar-heading" class="text-base font-semibold text-ink">{{ $periodLabel }}</h2>
                <p class="mt-1 text-xs text-ink/55">Shifts and appointments show their occupied time periods.</p>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('therapist-schedule-calendar', ['view' => $view, 'date' => $previousDate->toDateString()]) }}" class="rounded-lg border border-maroon/15 px-3 py-2 text-sm font-semibold text-ink hover:bg-cream" aria-label="Previous {{ $view }}">Previous</a>
                <a href="{{ route('therapist-schedule-calendar', ['view' => $view, 'date' => $nextDate->toDateString()]) }}" class="rounded-lg border border-maroon/15 px-3 py-2 text-sm font-semibold text-ink hover:bg-cream" aria-label="Next {{ $view }}">Next</a>
            </div>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-maroon/10 px-5 py-3">
            <nav class="flex gap-2" aria-label="Calendar view">
                @foreach (['day' => 'Day', 'week' => 'Week', 'month' => 'Month'] as $viewOption => $viewLabel)
                    <a href="{{ route('therapist-schedule-calendar', ['view' => $viewOption, 'date' => $focusDate->toDateString()]) }}" @class([
                        'rounded-lg px-3 py-2 text-sm font-semibold',
                        'bg-maroon text-white' => $view === $viewOption,
                        'border border-maroon/15 text-ink hover:bg-cream' => $view !== $viewOption,
                    ]) @if ($view === $viewOption) aria-current="page" @endif>{{ $viewLabel }}</a>
                @endforeach
            </nav>
            <a href="{{ route('therapist-schedule-calendar', ['view' => 'day', 'date' => $today]) }}" class="text-sm font-semibold text-maroon hover:underline">Today</a>
        </div>

        @if ($view === 'month')
            <div class="grid grid-cols-7 border-b border-maroon/10 bg-cream/75 text-center text-xs font-semibold text-ink/70">
                @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $weekday)
                    <div class="px-1 py-3 sm:px-3">{{ $weekday }}</div>
                @endforeach
            </div>
            <div class="grid grid-cols-7">
                @foreach ($calendarDays as $day)
                    @php
                        $dateKey = $day->toDateString();
                        $dayEvents = $eventsByDate->get($dateKey, collect());
                        $inCurrentMonth = $day->month === $focusDate->month;
                    @endphp
                    <div class="min-h-32 border-b border-r border-maroon/10 p-1.5 sm:min-h-40 sm:p-2 {{ $inCurrentMonth ? 'bg-white' : 'bg-cream/35 text-ink/40' }} {{ $dateKey === $today ? 'ring-2 ring-inset ring-gold' : '' }}">
                        <a href="{{ route('therapist-schedule-calendar', ['view' => 'day', 'date' => $dateKey]) }}" class="text-xs font-semibold hover:text-maroon sm:text-sm">{{ $day->day }}</a>
                        <div class="mt-1.5 space-y-1">
                            @foreach ($dayEvents->take(3) as $event)
                                <x-schedule-calendar-event :event="$event" :compact="true" />
                            @endforeach
                            @if ($dayEvents->count() > 3)
                                <p class="text-[10px] text-ink/55">+{{ $dayEvents->count() - 3 }} more</p>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @elseif ($view === 'week')
            <div class="grid gap-px bg-maroon/10 md:grid-cols-7">
                @foreach ($calendarDays as $day)
                    @php
                        $dateKey = $day->toDateString();
                        $dayEvents = $eventsByDate->get($dateKey, collect());
                    @endphp
                    <section class="min-h-60 bg-white p-3 {{ $dateKey === $today ? 'ring-2 ring-inset ring-gold' : '' }}" aria-label="{{ $day->format('l, F j') }}">
                        <a href="{{ route('therapist-schedule-calendar', ['view' => 'day', 'date' => $dateKey]) }}" class="text-sm font-semibold text-ink hover:text-maroon">{{ $day->format('D j') }}</a>
                        @forelse ($dayEvents as $event)
                            <x-schedule-calendar-event :event="$event" :stacked-time="true" class="mt-2" />
                        @empty
                            <p class="mt-3 text-xs text-ink/45">No shifts or appointments</p>
                        @endforelse
                    </section>
                @endforeach
            </div>
        @else
            @php($dayEvents = $eventsByDate->get($focusDate->toDateString(), collect()))
            <div class="divide-y divide-maroon/5">
                @forelse ($dayEvents as $event)
                    <div class="px-5 py-3">
                        <x-schedule-calendar-event :event="$event" />
                    </div>
                @empty
                    <p class="px-5 py-10 text-center text-sm text-ink/55">No shifts or appointments for this day.</p>
                @endforelse
            </div>
        @endif
    </section>
@endsection
