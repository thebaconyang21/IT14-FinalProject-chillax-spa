@props([
    'variant' => 'neutral',
    'icon' => 'eye',
    'href' => null,
    'type' => 'button',
])

@php
    $variantClasses = [
        'neutral' => 'border-maroon/15 bg-white text-maroon hover:border-gold hover:bg-gold/10',
        'gold' => 'border-gold/60 bg-gold/15 text-maroon hover:bg-gold/30',
        'amber' => 'border-amber-200 bg-amber-50 text-amber-800 hover:bg-amber-100',
        'emerald' => 'border-emerald-200 bg-emerald-50 text-emerald-800 hover:bg-emerald-100',
        'danger' => 'border-red-200 bg-red-50 text-red-700 hover:bg-red-100',
    ];
@endphp

@if ($href !== null)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5 whitespace-nowrap rounded-lg border px-3 py-2 text-xs font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-maroon '.$variantClasses[$variant]]) }}>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5 whitespace-nowrap rounded-lg border px-3 py-2 text-xs font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-maroon '.$variantClasses[$variant]]) }}>
@endif
    <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        @switch($icon)
            @case('eye')
                <path d="M2.25 12s3.25-6.75 9.75-6.75S21.75 12 21.75 12s-3.25 6.75-9.75 6.75S2.25 12 2.25 12Z"/>
                <circle cx="12" cy="12" r="3"/>
                @break
            @case('edit')
                <path d="M12 20h9"/>
                <path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L8 18l-4 1 1-4Z"/>
                @break
            @case('toggle-off')
            @case('toggle-on')
                <rect x="3" y="7" width="18" height="10" rx="5"/>
                <circle cx="{{ $icon === 'toggle-on' ? '16' : '8' }}" cy="12" r="3"/>
                @break
            @case('archive')
                <path d="M3 4h18v4H3z"/>
                <path d="M5 8v12h14V8"/>
                <path d="M10 12h4"/>
                @break
            @case('clock')
                <circle cx="12" cy="12" r="9"/>
                <path d="M12 7v5l3 2"/>
                @break
            @case('cancel')
                <circle cx="12" cy="12" r="9"/>
                <path d="m9 9 6 6m0-6-6 6"/>
                @break
            @case('receipt')
                <path d="M5 3h14v18l-3-2-4 2-4-2-3 2z"/>
                <path d="M9 8h6m-6 4h6m-6 4h3"/>
                @break
            @default
                @php throw new InvalidArgumentException("Unknown action icon [{$icon}]."); @endphp
        @endswitch
    </svg>
    <span>{{ $slot }}</span>
@if ($href !== null)
    </a>
@else
    </button>
@endif
