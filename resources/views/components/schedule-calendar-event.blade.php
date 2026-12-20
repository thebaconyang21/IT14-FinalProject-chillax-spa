@props(['event', 'compact' => false, 'stackedTime' => false])

@php
    $isAppointment = $event['type'] === 'appointment';
    $wrapperClass = $isAppointment
        ? 'border-blue-200 bg-blue-50 text-blue-900'
        : ($event['published'] ? 'border-emerald-200 bg-emerald-50 text-emerald-900' : 'border-amber-200 bg-amber-50 text-amber-900');
    $eventDetails = [
        $event['therapist'],
        $event['start']->format('l, F j, Y'),
        $event['start']->format('g:i A').'–'.$event['end']->format('g:i A'),
        $event['label'],
        $isAppointment
            ? str($event['status'])->replace('_', ' ')->title()
            : ($event['published'] ? 'Published shift' : 'Draft shift'),
    ];

    if ($isAppointment) {
        $eventDetails[] = 'Customer: '.$event['customer'];
    }

    $eventDetails = implode(' · ', $eventDetails);
@endphp

<article {{ $attributes->merge(['class' => 'group relative z-0 cursor-help rounded-lg border px-2.5 py-2 hover:z-50 focus:z-50 '.$wrapperClass, 'tabindex' => '0', 'aria-label' => $eventDetails]) }}>
    @if ($compact)
        <p class="truncate text-xs font-semibold">
            {{ $event['start']->format('g:i A') }}–{{ $event['end']->format('g:i A') }}
            · {{ $event['therapist'] }}
        </p>
    @elseif ($stackedTime)
        <div class="flex min-w-0 items-start justify-between gap-2">
            <div class="min-w-0">
                <p class="truncate text-xs font-semibold">{{ $event['therapist'] }}</p>
                <p class="mt-1 truncate text-xs">
                    {{ $event['label'] }}
                    @if (! $isAppointment && ! $event['published'])
                        · Draft
                    @elseif ($isAppointment)
                        · {{ str($event['status'])->replace('_', ' ')->title() }}
                    @endif
                </p>
                @if ($isAppointment)
                    <p class="mt-1 truncate text-xs text-ink/65">{{ $event['customer'] }}</p>
                @endif
            </div>
            <time class="shrink-0 text-right text-[10px] font-semibold leading-tight tabular-nums" datetime="{{ $event['start']->toIso8601String() }}">
                <span class="block">{{ $event['start']->format('g:i A') }}</span>
                <span class="mt-0.5 block font-medium opacity-75">to {{ $event['end']->format('g:i A') }}</span>
            </time>
        </div>
    @else
        <div class="flex min-w-0 items-center justify-between gap-2 text-xs font-semibold">
            <p class="truncate">{{ $event['therapist'] }}</p>
            <p class="shrink-0 whitespace-nowrap text-right">
                {{ $event['start']->format('g:i A') }}–{{ $event['end']->format('g:i A') }}
            </p>
        </div>
    @endif
    @if (! $stackedTime)
        <p class="truncate text-xs {{ $compact ? 'mt-0.5' : 'mt-1' }}">
            {{ $event['label'] }}
            @if (! $isAppointment && ! $event['published'])
                · Draft
            @elseif ($isAppointment)
                · {{ str($event['status'])->replace('_', ' ')->title() }}
            @endif
        </p>
    @endif
    @if ($isAppointment && ! $compact && ! $stackedTime)
        <p class="mt-1 truncate text-xs text-ink/65">{{ $event['customer'] }}</p>
    @endif
    <div role="tooltip" class="pointer-events-none absolute left-0 top-full z-50 mt-2 hidden w-64 max-w-[calc(100vw-2rem)] rounded-lg border border-maroon/15 bg-white p-3 text-left text-ink shadow-xl group-hover:block group-focus:block dark:border-slate-600 dark:bg-slate-900 dark:text-white">
        <p class="text-sm font-semibold">{{ $event['therapist'] }}</p>
        <p class="mt-1 text-xs text-ink/65 dark:text-slate-300">{{ $event['start']->format('l, F j, Y') }}</p>
        <p class="mt-2 text-sm font-medium">{{ $event['start']->format('g:i A') }}–{{ $event['end']->format('g:i A') }}</p>
        <p class="mt-1 text-xs">{{ $event['label'] }}</p>
        @if ($isAppointment)
            <p class="mt-1 text-xs text-ink/65 dark:text-slate-300">{{ str($event['status'])->replace('_', ' ')->title() }}</p>
            <p class="mt-1 text-xs text-ink/65 dark:text-slate-300">Customer: {{ $event['customer'] }}</p>
        @else
            <p class="mt-1 text-xs text-ink/65 dark:text-slate-300">{{ $event['published'] ? 'Published shift' : 'Draft shift' }}</p>
        @endif
    </div>
</article>
