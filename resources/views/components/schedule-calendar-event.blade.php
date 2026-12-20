@props(['event', 'compact' => false])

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

<article {{ $attributes->merge(['class' => 'cursor-help rounded-lg border px-2.5 py-2 '.$wrapperClass, 'title' => $eventDetails, 'aria-label' => $eventDetails]) }}>
    @if ($compact)
        <p class="truncate text-xs font-semibold">
            {{ $event['start']->format('g:i A') }}–{{ $event['end']->format('g:i A') }}
            · {{ $event['therapist'] }}
        </p>
    @else
        <div class="flex min-w-0 items-center justify-between gap-2 text-xs font-semibold">
            <p class="truncate">{{ $event['therapist'] }}</p>
            <p class="shrink-0 whitespace-nowrap text-right">
                {{ $event['start']->format('g:i A') }}–{{ $event['end']->format('g:i A') }}
            </p>
        </div>
    @endif
    <p class="truncate text-xs {{ $compact ? 'mt-0.5' : 'mt-1' }}">
        {{ $event['label'] }}
        @if (! $isAppointment && ! $event['published'])
            · Draft
        @elseif ($isAppointment)
            · {{ str($event['status'])->replace('_', ' ')->title() }}
        @endif
    </p>
    @if ($isAppointment && ! $compact)
        <p class="mt-1 truncate text-xs text-ink/65">{{ $event['customer'] }}</p>
    @endif
</article>
