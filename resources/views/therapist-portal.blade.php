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
        $isOffDuty = $therapist->availability_status === 'off_duty';
        $isInService = $therapist->availability_status === 'in_service';
        $previousWeek = $weekStart->copy()->subWeek()->toDateString();
        $nextWeek = $weekStart->copy()->addWeek()->toDateString();
    @endphp

    <header class="mb-6">
        <h1 class="font-display text-5xl leading-tight text-maroon dark:text-gold sm:text-6xl">Therapist Portal</h1>
        <p class="mt-1 text-sm text-ink/65 dark:text-slate-300">{{ $therapist->therapist_name }} · Manage your duty shifts and assigned sessions.</p>
    </header>

    <section class="mb-6 flex flex-wrap items-center justify-between gap-4 rounded-xl border border-maroon/10 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-900" aria-labelledby="duty-status-heading">
        <div>
            <h2 id="duty-status-heading" class="font-semibold text-ink dark:text-white">Duty Status</h2>
            <p class="mt-1 text-sm text-ink/60 dark:text-slate-300">
                Current status:
                <span class="font-semibold {{ $isOffDuty ? 'text-amber-700 dark:text-amber-300' : ($isInService ? 'text-blue-700 dark:text-blue-300' : 'text-emerald-700 dark:text-emerald-300') }}">
                    {{ $isOffDuty ? 'Off Duty' : ($isInService ? 'In Service' : 'Available') }}
                </span>
            </p>
            @if ($isInService)
                <p class="mt-1 text-xs text-ink/55 dark:text-slate-400">Finish your active session before changing duty status.</p>
            @endif
        </div>
        <form method="POST" action="{{ route('therapist.portal.availability') }}">
            @csrf
            @method('PATCH')
            <input type="hidden" name="availability_status" value="{{ $isOffDuty ? 'available' : 'off_duty' }}">
            <button type="submit" @disabled($isInService) class="rounded-lg px-4 py-2.5 text-sm font-semibold transition {{ $isOffDuty ? 'bg-emerald-700 text-white hover:bg-emerald-800' : 'bg-amber-600 text-white hover:bg-amber-700' }} disabled:cursor-not-allowed disabled:opacity-50">
                {{ $isOffDuty ? 'Return to Available' : 'Go Off Duty' }}
            </button>
        </form>
    </section>

    <section class="mb-6 overflow-hidden rounded-xl border border-maroon/10 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900" aria-labelledby="therapist-schedule-heading">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-maroon/10 px-5 py-4 dark:border-slate-700">
            <div>
                <h2 id="therapist-schedule-heading" class="text-base font-semibold text-ink dark:text-white">My Weekly Duty Schedule</h2>
                <p class="mt-1 text-xs text-ink/55 dark:text-slate-400">{{ $weekStart->format('M j') }} – {{ $weekEnd->format('M j, Y') }} · Changes immediately affect booking availability.</p>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('therapist.portal', ['week_start' => $previousWeek, 'date' => $queueDate]) }}" class="rounded-lg border border-maroon/15 px-3 py-2 text-sm font-semibold text-ink hover:bg-cream dark:border-slate-600 dark:text-white dark:hover:bg-slate-800" aria-label="Previous week">Previous</a>
                <a href="{{ route('therapist.portal', ['week_start' => $nextWeek, 'date' => $queueDate]) }}" class="rounded-lg border border-maroon/15 px-3 py-2 text-sm font-semibold text-ink hover:bg-cream dark:border-slate-600 dark:text-white dark:hover:bg-slate-800" aria-label="Next week">Next</a>
            </div>
        </div>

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

        <div class="overflow-x-auto">
            <table class="w-full min-w-[720px] text-left text-sm">
                <thead class="bg-cream/75 text-xs text-ink/70 dark:bg-slate-800 dark:text-slate-300">
                    <tr>
                        <th scope="col" class="px-5 py-3.5 font-semibold">Date</th>
                        <th scope="col" class="px-5 py-3.5 font-semibold">Start</th>
                        <th scope="col" class="px-5 py-3.5 font-semibold">End</th>
                        <th scope="col" class="px-5 py-3.5 text-right font-semibold">Shift Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-maroon/5 dark:divide-slate-700">
                    @forelse ($schedules as $schedule)
                        <tr>
                            <td class="whitespace-nowrap px-5 py-4 font-medium text-ink dark:text-white">{{ \Illuminate\Support\Carbon::parse($schedule->schedule_date)->format('l, M j, Y') }}</td>
                            <td class="whitespace-nowrap px-5 py-4 text-ink/70 dark:text-slate-300">{{ \Illuminate\Support\Carbon::parse($schedule->start_time)->format('g:i A') }}</td>
                            <td class="whitespace-nowrap px-5 py-4 text-ink/70 dark:text-slate-300">{{ \Illuminate\Support\Carbon::parse($schedule->end_time)->format('g:i A') }}</td>
                            <td class="px-5 py-4">
                                @if ($schedule->schedule_date >= $today)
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
@endsection
