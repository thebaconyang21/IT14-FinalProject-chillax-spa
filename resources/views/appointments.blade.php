@extends('layouts.app')

@section('title', 'Client Reception')
@section('breadcrumb', 'Client Reception')

@section('content')
@php
    $statusLabels = ['pending'=>'Pending','confirmed'=>'Confirmed','arrived'=>'Arrived','in_service'=>'In Service','service_finished'=>'Service Finished','completed'=>'Completed','cancelled'=>'Cancelled'];
    $transitions = ['pending'=>['confirmed','arrived','cancelled'],'confirmed'=>['arrived','cancelled'],'arrived'=>['in_service','cancelled'],'in_service'=>['cancelled'],'service_finished'=>[],'completed'=>[],'cancelled'=>[]];
    $activeTab = request('tab') === 'appointment' ? 'appointment' : 'walk_in';
    $nowTime = now('Asia/Manila')->format('H:i');
    $appointmentDateValue = old('appointment_date');
    if (! is_string($appointmentDateValue) || $appointmentDateValue < $today) {
        $appointmentDateValue = $today;
    }
    $availabilityDateValue = $date < $today ? $today : $date;
@endphp

@if (session('success'))<div class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">{{ session('success') }}</div>@endif
@if (session('error'))<div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ session('error') }}</div>@endif
@if ($errors->any())<div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert"><ul class="list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

<header class="mb-5 flex flex-wrap items-start justify-between gap-3" id="appointment-print-header">
    <div><h1 class="font-display text-4xl text-maroon sm:text-5xl">Client Reception</h1><p id="print-date" class="hidden">Date: {{ \Illuminate\Support\Carbon::parse($date)->format('M j, Y') }}</p><p class="mt-1 text-sm text-ink/65">Accommodate walk-in customers or create an appointment.</p></div>
    <button id="print-schedule" type="button" class="no-print rounded-lg border border-maroon/20 bg-white px-3 py-2 text-sm font-semibold text-maroon hover:bg-cream">Print Schedule</button>
</header>

<div class="no-print mb-4 grid grid-cols-2 gap-2" role="tablist" aria-label="Reception type">
    <button type="button" data-tab="walk_in" role="tab" aria-selected="{{ $activeTab === 'walk_in' ? 'true' : 'false' }}" class="reception-tab rounded-lg border-2 border-maroon px-4 py-3 text-sm font-bold {{ $activeTab === 'walk_in' ? 'bg-maroon text-white' : 'bg-cream text-maroon' }}">♙ &nbsp;Walk-In</button>
    <button type="button" data-tab="appointment" role="tab" aria-selected="{{ $activeTab === 'appointment' ? 'true' : 'false' }}" class="reception-tab rounded-lg border-2 border-maroon px-4 py-3 text-sm font-bold {{ $activeTab === 'appointment' ? 'bg-maroon text-white' : 'bg-cream text-maroon' }}">▣ &nbsp;Appointment</button>
</div>

<form id="reception-form" method="POST" action="{{ route('appointments.store') }}" class="no-print mb-8 grid gap-4 lg:grid-cols-2">
    @csrf
    <input id="appointment-type" type="hidden" name="appointment_type" value="{{ $activeTab === 'walk_in' ? 'walk_in' : 'advance' }}">
    <input id="customer-id" type="hidden" name="customer_id" value="{{ old('customer_id') }}">
    <section class="rounded-xl border border-maroon/10 bg-white p-4 shadow-sm sm:p-5">
        <h2 class="mb-4 font-semibold text-ink">Customer Details</h2>
        <div class="flex gap-2"><div class="relative min-w-0 flex-1"><input id="customer-search" type="search" autocomplete="off" placeholder="Search customer..." class="h-11 w-full rounded-lg border border-maroon/15 px-3 text-sm focus:border-maroon focus:outline-none"><div id="customer-results" class="absolute z-20 mt-1 hidden max-h-56 w-full overflow-auto rounded-lg border bg-white shadow-lg"></div></div><button id="open-customer-modal" type="button" class="shrink-0 rounded-lg bg-maroon px-3 text-sm font-semibold text-white">+ New Customer</button></div>
        <div id="selected-customer" class="mt-4 hidden rounded-lg bg-cream/70 p-3 text-sm"><p class="text-xs text-ink/55">Name</p><p id="selected-name" class="font-semibold"></p><p class="mt-2 text-xs text-ink/55">Contact</p><p id="selected-contact"></p></div>
        <p id="customer-required" class="mt-3 text-xs text-ink/50">Search and select a customer to continue.</p>
    </section>
    <section class="rounded-xl border border-maroon/10 bg-white p-4 shadow-sm sm:p-5">
        <h2 class="mb-4 font-semibold text-ink">Service Selection</h2>
        <label class="block text-xs font-semibold text-ink/70" for="service-select">Service</label>
        <select id="service-select" name="service_id" required class="mt-1 h-11 w-full rounded-lg border border-maroon/15 bg-white px-3 text-sm"><option value="">Choose a service</option>
        @foreach ($services as $service)
            @php
                $servicePriceDate = $activeTab === 'walk_in'
                    ? now('Asia/Manila')->toDateString()
                    : old('appointment_date', $date);
                $servicePriceTime = $activeTab === 'walk_in'
                    ? $nowTime
                    : old('appointment_time', $nowTime);
                $price = app(\App\Services\AppointmentScheduler::class)->priceFor($service, $servicePriceDate, $servicePriceTime);
            @endphp
            <option value="{{ $service->id }}" data-name="{{ $service->service_name }}" data-combo="{{ $service->is_combo ? 'true' : 'false' }}" data-duration="{{ $service->duration }}" data-happy="{{ $service->happy_hour_price ?? '' }}" data-regular="{{ $service->regular_price ?? '' }}" {{ $price === null ? 'disabled' : '' }} @selected(old('service_id') == $service->id)>{{ $service->service_name }} ({{ $service->duration }} mins) - {{ $price === null ? 'Not offered now' : '₱'.number_format($price, 2) }}</option>
        @endforeach</select>
        <fieldset class="mt-4"><legend class="mb-2 text-xs font-semibold text-ink/70">Add-ons (Optional)</legend><div class="grid gap-2 sm:grid-cols-2">@foreach ($addons as $addon)<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="addon_ids[]" value="{{ $addon->id }}" data-addon @checked(in_array($addon->id, (array) old('addon_ids', []))) @disabled(! $addon->is_active) class="rounded border-maroon/30 text-maroon"><span>{{ $addon->addon_name }} (+₱{{ number_format($addon->price, 2) }})</span></label>@endforeach</div><p id="combo-hint" class="mt-2 hidden text-xs text-maroon">Combo requires at least one add-on; the first add-on is included in the combo price.</p></fieldset>
        <div id="appointment-slot" class="mt-4 hidden grid gap-3 sm:grid-cols-2"><label class="text-xs font-semibold">Date<input id="appointment-date" type="date" name="appointment_date" min="{{ $today }}" value="{{ $appointmentDateValue }}" class="mt-1 h-11 w-full rounded-lg border border-maroon/15 px-3 text-sm"></label><label class="text-xs font-semibold">Time<input id="appointment-time" type="time" name="appointment_time" value="{{ old('appointment_time') }}" class="mt-1 h-11 w-full rounded-lg border border-maroon/15 px-3 text-sm"></label><label class="text-xs font-semibold sm:col-span-2">Available Therapist<select id="therapist-select" name="therapist_id" class="mt-1 h-11 w-full rounded-lg border border-maroon/15 bg-white px-3 text-sm"><option value="">Select service, date, and time first</option></select></label><p id="availability-message" class="hidden text-xs text-ink/60 sm:col-span-2"></p></div>
        <button id="start-button" type="button" class="mt-5 w-full rounded-lg bg-maroon px-4 py-3 text-sm font-bold text-white hover:bg-maroon/90">Assign Therapist &amp; Start Service</button>
    </section>
</form>

<section class="no-print mb-6 rounded-xl border border-maroon/10 bg-white p-4 shadow-sm sm:p-5" aria-labelledby="availability-checker-heading">
    <h2 id="availability-checker-heading" class="text-lg font-semibold text-ink">Therapist Availability Checker</h2>
    <p class="mt-1 text-sm text-ink/60">Check which therapists are free or booked for a service, date, and time.</p>
    <form id="availability-checker-form" class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_1.5fr_auto]">
        <label class="text-xs font-medium text-ink/70">Date<input id="availability-checker-date" type="date" value="{{ $availabilityDateValue }}" min="{{ $today }}" required class="mt-1 h-11 w-full rounded-lg border border-maroon/15 px-3 text-sm"></label>
        <label class="text-xs font-medium text-ink/70">Time<input id="availability-checker-time" type="time" value="{{ $nowTime }}" required class="mt-1 h-11 w-full rounded-lg border border-maroon/15 px-3 text-sm"></label>
        <label class="text-xs font-medium text-ink/70">Service<select id="availability-checker-service" required class="mt-1 h-11 w-full rounded-lg border border-maroon/15 bg-white px-3 text-sm"><option value="">Select a service</option>@foreach ($services as $service)<option value="{{ $service->id }}">{{ $service->service_name }} · {{ $service->duration }} min</option>@endforeach</select></label>
        <button type="submit" class="min-h-11 self-end rounded-lg bg-maroon px-4 py-2 text-sm font-semibold text-white hover:bg-maroon/90">Check Availability</button>
    </form>
    <p id="availability-checker-message" class="mt-3 hidden text-sm text-ink/65" role="status" aria-live="polite"></p>
    <div id="availability-checker-results" class="mt-3 hidden overflow-x-auto rounded-lg border border-maroon/10">
        <table class="w-full min-w-[22rem] text-left text-sm">
            <thead class="bg-cream/70 text-xs uppercase tracking-wide text-ink/60"><tr><th class="px-4 py-3">Therapist</th><th class="px-4 py-3">Slot status</th></tr></thead>
            <tbody id="availability-checker-results-body" class="divide-y divide-maroon/5"></tbody>
        </table>
    </div>
</section>

@if ($upcomingReminder)<aside class="no-print mb-4 rounded-xl border border-gold/40 bg-gold/10 p-4"><div class="flex flex-wrap items-center justify-between gap-3"><div><h2 class="text-sm font-bold text-maroon">Upcoming Reminder</h2><p class="mt-1 text-sm text-ink">{{ \Illuminate\Support\Carbon::parse($upcomingReminder->appointment_time)->format('g:i A') }} · {{ $upcomingReminder->customer->customer_name }}</p><p class="text-xs text-ink/60">{{ $upcomingReminder->service->service_name }} · {{ $upcomingReminder->therapist->therapist_name }} · In {{ $minutesUntilReminder }} {{ \Illuminate\Support\Str::plural('min',$minutesUntilReminder) }}</p></div><x-action-button icon="eye" variant="neutral" data-reminder-id="{{ $upcomingReminder->id }}">View Appointment</x-action-button></div></aside>@endif
<section id="appointments-table-section" class="overflow-hidden rounded-xl border border-maroon/10 bg-white shadow-sm">
    <div class="border-b border-maroon/10 p-4"><div class="mb-3 flex flex-wrap items-center justify-between gap-2"><h2 class="font-display text-3xl text-maroon">Appointments</h2></div>
        <form method="GET" action="{{ route('appointments') }}" class="grid gap-2 sm:grid-cols-2 lg:grid-cols-[1fr_1.2fr_1fr_1.3fr_auto]">
            <input type="date" name="date" value="{{ $date }}" class="h-10 rounded-lg border border-maroon/15 px-3 text-sm" aria-label="Date">
            <select name="service_id" class="h-10 rounded-lg border border-maroon/15 bg-white px-3 text-sm"><option value="">All Services</option>@foreach ($services as $service)<option value="{{ $service->id }}" @selected((string)$serviceId === (string)$service->id)>{{ $service->service_name }}</option>@endforeach</select>
            <select name="status" class="h-10 rounded-lg border border-maroon/15 bg-white px-3 text-sm"><option value="all">All Status</option>@foreach ($statusLabels as $key=>$label)<option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>@endforeach</select>
            <input type="search" name="search" value="{{ $search }}" placeholder="Customer name" class="h-10 rounded-lg border border-maroon/15 px-3 text-sm">
            <button class="h-10 rounded-lg bg-maroon px-5 text-sm font-semibold text-white">Search</button>
        </form>
    </div>
    <div class="overflow-x-auto"><table id="appointments-table" class="w-full min-w-[850px] text-left text-sm"><thead class="bg-cream/75 text-xs text-ink/70"><tr><th class="px-3 py-3">#</th><th class="px-3 py-3">Customer Name</th><th class="px-3 py-3">Service</th><th class="px-3 py-3">Date &amp; Time</th><th class="px-3 py-3">Therapist</th><th class="px-3 py-3">Status</th><th class="px-3 py-3">Actions</th></tr></thead><tbody class="divide-y divide-maroon/5">
    @forelse ($appointments as $appointment)
        <tr
            data-appointment-row
            data-id="{{ $appointment->id }}"
            data-show="{{ route('appointments.show', $appointment) }}"
            data-status="{{ $appointment->appointment_status }}"
            data-pos="{{ route('pos', ['appointment' => $appointment->id]) }}"
            data-end-early-url="{{ route('appointments.end-early', $appointment) }}"
            data-customer="{{ $appointment->customer->customer_name }}"
            data-contact="{{ $appointment->customer->contact_number }}"
            data-service="{{ $appointment->service->service_name }}"
            data-therapist="{{ $appointment->therapist->therapist_name }}"
            data-date="{{ $appointment->appointment_date }}"
            data-time="{{ \Illuminate\Support\Carbon::parse($appointment->appointment_time)->format('g:i A') }}"
            data-type="{{ $appointment->appointment_type ?? 'advance' }}"
            data-edit="{{ route('appointments.update', $appointment) }}"
            class="hover:bg-cream/40 {{ (string) (request('highlight') ?: session('highlight_appointment_id')) === (string) $appointment->id ? 'bg-gold/20 ring-2 ring-inset ring-gold' : '' }}">
            <td class="px-3 py-3">{{ $appointments->firstItem() + $loop->index }}</td>
            <td class="px-3 py-3 font-medium">{{ $appointment->customer->customer_name }} <span class="ml-1 rounded-full bg-cream px-2 py-0.5 text-[10px]">{{ ($appointment->appointment_type ?? 'advance') === 'walk_in' ? 'Walk-in' : 'Advance' }}</span></td>
            <td class="px-3 py-3">{{ $appointment->service->service_name }}</td>
            <td class="px-3 py-3">{{ \Illuminate\Support\Carbon::parse($appointment->appointment_date)->format('M j, Y') }}<br>{{ \Illuminate\Support\Carbon::parse($appointment->appointment_time)->format('g:i A') }}</td>
            <td class="px-3 py-3">{{ $appointment->therapist->therapist_name }}</td>
            <td class="px-3 py-3">
                <span class="appointment-status appointment-status--{{ $appointment->appointment_status }} px-2.5 py-1 text-xs font-semibold">{{ $statusLabels[$appointment->appointment_status] }}</span>
                @if ($appointment->actual_ended_at)
                    <span class="ml-1 rounded-full bg-gold/25 px-2 py-1 text-xs font-semibold text-maroon">Ended Early</span>
                    @if ($appointment->early_end_reason)
                        <p class="mt-1 max-w-48 text-xs text-ink/60">{{ $appointment->early_end_reason }}</p>
                    @endif
                @endif
            </td>
            <td class="px-3 py-3">
                <div class="flex items-center justify-end gap-2 whitespace-nowrap">
                    <x-action-button icon="eye" variant="neutral" data-view>View Details</x-action-button>
                    @if (in_array($appointment->appointment_status, ['pending', 'confirmed']))
                        <x-action-button icon="edit" variant="gold" data-edit-button>Edit Appointment</x-action-button>
                    @endif
                    @if (in_array($appointment->appointment_status, ['arrived', 'in_service']))
                        <x-action-button icon="clock" variant="amber" data-end-early>End Session Early</x-action-button>
                    @endif
                    @if (in_array($appointment->appointment_status, ['pending', 'confirmed', 'arrived', 'in_service']))
                        <x-action-button icon="cancel" variant="danger" data-cancel>Cancel Appointment</x-action-button>
                        <form class="hidden" data-cancel-form method="POST" action="{{ route('appointments.status', $appointment) }}">
                            @csrf
                            @method('PATCH')
                            <input name="status" value="cancelled">
                        </form>
                    @endif
                </div>
            </td>
        </tr>
    @empty<tr><td colspan="7" class="px-4 py-10 text-center text-ink/55">No appointments found.</td></tr>@endforelse
    </tbody></table></div><div class="border-t border-maroon/10 px-4 py-3">{{ $appointments->links() }}</div>
</section>

<div id="therapist-modal" class="fixed inset-0 z-[70] hidden items-center justify-center overflow-y-auto bg-ink/60 p-4">
    <section class="my-auto max-h-[calc(100vh-2rem)] w-full max-w-lg overflow-y-auto rounded-xl bg-white p-5 shadow-xl" role="dialog" aria-modal="true" aria-labelledby="walkin-therapist-title">
        <div class="flex items-center justify-between gap-4">
            <h2 id="walkin-therapist-title" class="text-lg font-bold text-maroon">Assign Therapist</h2>
            <button type="button" data-close="therapist-modal" aria-label="Close" class="rounded p-1 text-ink/60 hover:bg-cream">✕</button>
        </div>
        <p class="mt-2 text-sm text-ink/65">Choose a start time for today. For another date, use the Appointment tab.</p>
        <label class="mt-4 block text-xs font-semibold text-ink/70">Start time<input id="walkin-time" type="time" min="{{ $nowTime }}" value="{{ $nowTime }}" required class="mt-1 h-11 w-full rounded-lg border border-maroon/15 px-3 text-sm"></label>
        <p class="mt-3 text-xs text-ink/60">“Current status” describes the therapist now. The second line says whether they can take the selected time.</p>
        <p id="walkin-availability-message" class="mt-3 text-sm text-ink/65" role="status" aria-live="polite">Choose a service and start time to check therapists.</p>
        <div id="walkin-therapist-list" class="mt-3 space-y-2" role="radiogroup" aria-label="Therapists available at the selected start time"></div>
        <button id="confirm-start" type="button" disabled class="mt-4 w-full rounded-lg bg-maroon px-4 py-3 font-semibold text-white hover:bg-maroon/90 disabled:cursor-not-allowed disabled:opacity-50">Confirm &amp; Start</button>
    </section>
</div>
<div id="customer-modal" class="fixed inset-0 z-[70] hidden items-center justify-center bg-ink/60 p-4"><form id="customer-form" class="w-full max-w-sm rounded-xl bg-white p-5 shadow-xl"><div class="mb-4 flex justify-between"><h2 class="text-lg font-bold text-maroon">New Customer</h2><button type="button" data-close="customer-modal">✕</button></div><label class="mb-3 block text-sm">Name<input name="customer_name" required maxlength="100" class="mt-1 h-11 w-full rounded-lg border px-3"></label><label class="block text-sm">PH mobile number<input name="contact_number" required pattern="(09|\+639)\d{9}" placeholder="09171234567" class="mt-1 h-11 w-full rounded-lg border px-3"></label><p id="customer-error" class="mt-2 hidden text-sm text-red-700"></p><button class="mt-4 w-full rounded-lg bg-maroon px-4 py-3 font-semibold text-white">Save and Select</button></form></div>
<div id="details-modal" class="fixed inset-0 z-[70] hidden items-center justify-center overflow-y-auto bg-ink/60 p-4"><section class="my-auto max-h-[calc(100vh-2rem)] w-full max-w-lg overflow-y-auto rounded-xl bg-white p-5 shadow-xl" role="dialog" aria-modal="true"><div class="flex justify-between"><h2 class="text-xl font-bold text-maroon">Appointment Details</h2><button type="button" data-close="details-modal">✕</button></div><dl id="detail-content" class="my-4 grid grid-cols-2 gap-3 text-sm"></dl><form id="status-form" method="POST" class="hidden">@csrf @method('PATCH')<label class="text-sm font-semibold">Update status<select name="status" id="status-select" class="my-2 h-11 w-full rounded-lg border px-3"></select></label><button class="w-full rounded-lg bg-maroon p-3 font-semibold text-white">Save Status</button></form><a id="detail-pos" class="mt-3 hidden block w-full rounded-lg bg-maroon p-3 text-center font-semibold text-white hover:bg-maroon/90 focus:outline-none focus:ring-2 focus:ring-gold focus:ring-offset-2">Proceed to POS</a></section></div>
<div id="cancel-confirm-modal" class="fixed inset-0 z-[80] hidden items-center justify-center overflow-y-auto bg-ink/60 p-4">
    <section class="my-auto w-full max-w-md rounded-xl bg-white p-6 shadow-xl" role="alertdialog" aria-modal="true" aria-labelledby="cancel-confirm-title" aria-describedby="cancel-confirm-message">
        <div class="flex items-start justify-between gap-4">
            <h2 id="cancel-confirm-title" class="text-xl font-bold text-maroon">Cancel Appointment?</h2>
            <button type="button" data-close="cancel-confirm-modal" aria-label="Close cancellation confirmation" class="rounded p-1 text-ink/60 hover:bg-cream hover:text-ink">✕</button>
        </div>
        <p id="cancel-confirm-message" class="mt-3 text-sm leading-6 text-ink/70">The appointment record will be kept with Cancelled status.</p>
        <div class="mt-6 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <button type="button" data-close="cancel-confirm-modal" class="rounded-lg border border-maroon/20 px-4 py-2.5 text-sm font-semibold text-ink hover:bg-cream">Keep Appointment</button>
            <button id="confirm-cancel-appointment" type="button" class="rounded-lg bg-red-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-red-800 focus:outline-none focus:ring-2 focus:ring-red-500 focus:ring-offset-2">Cancel Appointment</button>
        </div>
    </section>
</div>
<div id="end-early-modal" class="fixed inset-0 z-[70] hidden items-center justify-center bg-ink/60 p-4"><form id="end-early-form" method="POST" class="w-full max-w-md rounded-xl bg-white p-5 shadow-xl">@csrf @method('PATCH')<div class="mb-4 flex items-center justify-between"><h2 class="text-xl font-bold text-maroon">End Session Early</h2><button type="button" data-close="end-early-modal" aria-label="Close">✕</button></div><p class="mb-4 rounded-lg bg-gold/15 p-3 text-sm text-ink"><strong>Full session pricing still applies.</strong> The reserved service price and add-on prices stay unchanged for POS checkout.</p><label class="mb-4 block text-sm font-medium text-ink">Reason (optional)<input type="text" name="early_end_reason" maxlength="255" class="mt-1 h-11 w-full rounded-lg border border-maroon/15 px-3"></label><label class="mb-5 flex items-start gap-2 text-sm text-ink"><input type="checkbox" name="waive_charge" value="1" class="mt-0.5 rounded border-maroon/30 text-maroon"><span>Waive charge / Cancel session instead of sending to POS</span></label><button class="w-full rounded-lg bg-maroon p-3 font-semibold text-white">End Session</button></form></div>
<div id="edit-modal" class="fixed inset-0 z-[70] hidden items-center justify-center overflow-y-auto bg-ink/60 p-4">
    <form id="edit-form" method="POST" class="my-auto w-full max-w-lg rounded-xl bg-white p-5 shadow-xl">
        @csrf
        @method('PUT')
        <div class="mb-4 flex justify-between">
            <h2 class="text-xl font-bold text-maroon">Edit Appointment</h2>
            <button type="button" data-close="edit-modal">✕</button>
        </div>
        <label class="mb-3 block text-sm">Customer
            <select id="edit-customer" name="customer_id" required class="mt-1 h-11 w-full rounded-lg border px-3">
                <option value="">Select a customer</option>
                @foreach ($customers as $customer)
                    <option value="{{ $customer->id }}">{{ $customer->customer_name }}</option>
                @endforeach
            </select>
        </label>
        <label class="mb-3 block text-sm">Service
            <select id="edit-service" name="service_id" required class="mt-1 h-11 w-full rounded-lg border px-3">
                @foreach ($services as $service)
                    <option value="{{ $service->id }}">{{ $service->service_name }}</option>
                @endforeach
            </select>
        </label>
        <div class="grid grid-cols-2 gap-3">
            <label class="text-sm">Date<input id="edit-date" name="appointment_date" type="date" required min="{{ $today }}" class="mt-1 h-11 w-full rounded-lg border px-2"></label>
            <label class="text-sm">Time<input id="edit-time" name="appointment_time" type="time" required class="mt-1 h-11 w-full rounded-lg border px-2"></label>
        </div>
        <fieldset class="mt-3">
            <legend class="mb-2 text-sm font-medium">Add-ons</legend>
            <div class="grid gap-2 sm:grid-cols-2">
                @foreach ($addons as $addon)
                    <label class="flex items-center gap-2 text-sm">
                        <input type="checkbox" name="addon_ids[]" value="{{ $addon->id }}" data-edit-addon data-active="{{ $addon->is_active ? 'true' : 'false' }}" class="rounded border-maroon/30 text-maroon">
                        <span>{{ $addon->addon_name }} (+₱{{ number_format((float) $addon->price, 2) }})</span>
                    </label>
                @endforeach
            </div>
        </fieldset>
        <label class="my-3 block text-sm">Available Therapist
            <select id="edit-therapist" name="therapist_id" required class="mt-1 h-11 w-full rounded-lg border px-3"></select>
        </label>
        <button class="mt-2 w-full rounded-lg bg-maroon p-3 font-semibold text-white">Save Appointment</button>
    </form>
</div>

<style>
@media print { body * {visibility:hidden!important} #appointment-print-header,#appointment-print-header *,#appointments-table-section,#appointments-table-section * {visibility:visible!important} #print-date{display:block!important} #appointment-print-header{position:absolute;top:0;left:0;width:100%} #appointments-table-section{position:absolute;top:5rem;left:0;width:100%;border:0;box-shadow:none} #appointments-table{min-width:0!important}.no-print{display:none!important} }
</style>
<script>
(() => {
const csrf=document.querySelector('meta[name="csrf-token"]').content, form=document.getElementById('reception-form'), mode=document.getElementById('appointment-type'), service=document.getElementById('service-select'), customerId=document.getElementById('customer-id'), search=document.getElementById('customer-search'), results=document.getElementById('customer-results');
const urls={search:@json(route('customers.search')),customer:@json(route('customers.store')),availability:@json(route('appointments.available-therapists')),therapistAvailability:@json(route('appointments.therapist-availability')),status:@json(route('appointments.status',['appointment'=>'__ID__']))};
const happyHourStart=@json(config('spa.happy_hour.start')),happyHourEnd=@json(config('spa.happy_hour.end'));
function modal(id,on){const el=document.getElementById(id);el.classList.toggle('hidden',!on);el.classList.toggle('flex',on)}
const openCustomerModalButton=document.getElementById('open-customer-modal');
function closeCustomerModal(){modal('customer-modal',false);openCustomerModalButton.hidden=false;openCustomerModalButton.classList.remove('hidden');openCustomerModalButton.disabled=false;openCustomerModalButton.focus()}
function selectCustomer(data){customerId.value=data.id;document.getElementById('selected-name').textContent=data.name;document.getElementById('selected-contact').textContent=data.contact||'—';document.getElementById('selected-customer').classList.remove('hidden');document.getElementById('customer-required').classList.add('hidden');search.value=data.name;results.classList.add('hidden')}
let debounce;search.addEventListener('input',()=>{clearTimeout(debounce);customerId.value='';document.getElementById('selected-customer').classList.add('hidden');if(!search.value.trim()){results.classList.add('hidden');return}debounce=setTimeout(async()=>{const response=await fetch(urls.search+'?q='+encodeURIComponent(search.value));const rows=await response.json();results.innerHTML='';rows.slice(0,5).forEach(row=>{const button=document.createElement('button');button.type='button';button.className='block w-full px-3 py-2 text-left text-sm hover:bg-cream';button.textContent=row.name+' · '+(row.contact||'');button.onclick=()=>selectCustomer(row);results.append(button)});results.classList.toggle('hidden',rows.length===0)},300)});
openCustomerModalButton.onclick=()=>{openCustomerModalButton.hidden=false;openCustomerModalButton.classList.remove('hidden');modal('customer-modal',true)};
document.getElementById('customer-form').addEventListener('submit',async e=>{
    e.preventDefault();
    const customerForm=e.currentTarget,error=document.getElementById('customer-error');
    error.classList.add('hidden');
    const response=await fetch(urls.customer,{method:'POST',headers:{'X-CSRF-TOKEN':csrf,'Accept':'application/json','Content-Type':'application/json'},body:JSON.stringify(Object.fromEntries(new FormData(customerForm)))});
    const data=await response.json();
    if(!response.ok){error.textContent=Object.values(data.errors||{}).flat().join(' ');error.classList.remove('hidden');return}
    selectCustomer(data);
    closeCustomerModal();
    customerForm.reset();
});
function setMode(value){mode.value=value==='walk_in'?'walk_in':'advance';document.getElementById('appointment-slot').classList.toggle('hidden',value!=='appointment');document.getElementById('appointment-date').required=value==='appointment';document.getElementById('appointment-time').required=value==='appointment';document.getElementById('therapist-select').required=value==='appointment';document.getElementById('therapist-select').disabled=value!=='appointment';document.getElementById('start-button').textContent=value==='appointment'?'Book Appointment':'Assign Therapist & Start Service';document.querySelectorAll('.reception-tab').forEach(b=>{const on=b.dataset.tab===value;b.setAttribute('aria-selected',on);b.classList.toggle('bg-maroon',on);b.classList.toggle('text-white',on);b.classList.toggle('bg-cream',!on)});const url=new URL(location.href);if(value==='appointment')url.searchParams.set('tab','appointment');else url.searchParams.delete('tab');history.replaceState({},'',url)}
document.querySelectorAll('.reception-tab').forEach(b=>b.onclick=()=>setMode(b.dataset.tab));setMode(@json($activeTab));
function priceFor(option,time){if(!option?.value)return null;const isHappyHour=time>=happyHourStart&&time<happyHourEnd;const price=isHappyHour?option.dataset.happy:option.dataset.regular;return price===''?null:price}
function updatePrices(){const time=mode.value==='walk_in'?@json($nowTime):document.getElementById('appointment-time').value||@json($nowTime);[...service.options].slice(1).forEach(o=>{let price=priceFor(o,time);o.disabled=price===null;o.textContent=`${o.dataset.name} (${o.dataset.duration} mins) - ${price===null?(mode.value==='appointment'?'Not offered at selected time':'Not offered now'):'₱'+Number(price).toFixed(2)}`})}
function checkCombo(){const combo=service.selectedOptions[0]?.dataset.combo==='true';const hint=document.getElementById('combo-hint');hint.classList.toggle('hidden',!combo)}
const walkInTime=document.getElementById('walkin-time'),walkInTherapistList=document.getElementById('walkin-therapist-list'),walkInMessage=document.getElementById('walkin-availability-message'),confirmStart=document.getElementById('confirm-start');
function updateWalkInTimeMinimum(){walkInTime.min=@json($nowTime);if(walkInTime.value<walkInTime.min)walkInTime.value=walkInTime.min}
function updateWalkInConfirmButton(){confirmStart.disabled=!walkInTherapistList.querySelector('input[name="walkin_therapist_id"]:checked');const startsLater=walkInTime.value>@json($nowTime);confirmStart.textContent=startsLater?'Book Appointment for Later':'Confirm & Start Service'}
async function refreshWalkInTherapists(){
    walkInTherapistList.replaceChildren();
    confirmStart.disabled=true;
    if(!service.value||!walkInTime.value){walkInMessage.textContent='Choose a service and start time to check therapists.';return}
    walkInMessage.textContent='Checking therapists for this start time...';
    try{
        const query=new URLSearchParams({service_id:service.value,appointment_date:@json($today),appointment_time:walkInTime.value,include_current_status:'1'});
        const response=await fetch(urls.therapistAvailability+'?'+query,{headers:{Accept:'application/json'}});
        const people=await response.json();
        if(!response.ok)throw new Error(Object.values(people.errors||{}).flat().join(' ')||people.message||'Unable to check therapists.');
        if(!people.length){walkInMessage.textContent='No active therapists were found.';return}
        walkInMessage.textContent='Therapist status at the selected start time:';
        people.forEach(person=>{
            const label=document.createElement('label'),radio=document.createElement('input'),details=document.createElement('span'),name=document.createElement('span'),statusGroup=document.createElement('span'),currentStatus=document.createElement('span'),slotStatus=document.createElement('span'),canSelect=person.status==='free';
            label.className='flex items-center justify-between gap-3 rounded-lg border border-maroon/10 p-3 '+(canSelect?'cursor-pointer hover:border-maroon/40 hover:bg-cream/40':'cursor-not-allowed bg-cream/35 opacity-75');
            radio.type='radio';radio.name='walkin_therapist_id';radio.value=person.id;radio.disabled=!canSelect;radio.className='sr-only';radio.addEventListener('change',updateWalkInConfirmButton);
            details.className='min-w-0 flex-1';name.className='block truncate text-sm font-semibold text-ink';name.textContent=person.name;
            statusGroup.className='flex shrink-0 flex-col items-end gap-1';currentStatus.className='rounded-full px-2.5 py-1 text-xs font-semibold '+(person.current_status_label==='In Service'?'bg-violet-100 text-violet-800':person.current_status_label==='Off Duty'?'bg-slate-100 text-slate-700':'bg-emerald-100 text-emerald-800');currentStatus.textContent=(person.current_status_label==='Available'?'Available now':person.current_status_label)+(person.in_service_until?' · until '+person.in_service_until:'');
            slotStatus.className='max-w-48 text-right text-[11px] text-ink/60';slotStatus.textContent=person.slot_reason;details.append(name);statusGroup.append(currentStatus,slotStatus);label.append(radio,details,statusGroup);walkInTherapistList.append(label);
        });
        if(!people.some(person=>person.status==='free'))walkInMessage.textContent='No therapist is free for this service at the selected time. Choose a later time or date.';
    }catch(error){walkInMessage.textContent=error instanceof Error?error.message:'Unable to check therapists.';console.error(error)}
}
walkInTime.addEventListener('change',refreshWalkInTherapists);service.onchange=()=>{checkCombo();updatePrices();updateAvailability();if(!document.getElementById('therapist-modal').classList.contains('hidden'))refreshWalkInTherapists()};document.getElementById('appointment-time').onchange=()=>{updatePrices();updateAvailability()};document.getElementById('appointment-date').onchange=updateAvailability;checkCombo();updatePrices();updateWalkInTimeMinimum();
async function loadTherapists(target,walkin=false,appointmentId=null){const editing=target.id==='edit-therapist',serviceSelect=document.getElementById(editing?'edit-service':'service-select'),selectedService=serviceSelect.value,date=walkin?null:document.getElementById(editing?'edit-date':'appointment-date').value,time=walkin?null:document.getElementById(editing?'edit-time':'appointment-time').value;if(!selectedService||(!walkin&&(!date||!time)))return [];if(!editing&&!walkin&&serviceSelect.selectedOptions[0]?.disabled){target.innerHTML='<option value="">Service unavailable at selected time</option>';return []}let q=new URLSearchParams({service_id:selectedService,appointment_type:walkin?'walk_in':'advance'});if(date)q.set('appointment_date',date);if(time)q.set('appointment_time',time);if(appointmentId)q.set('appointment_id',appointmentId);const response=await fetch(urls.availability+'?'+q);const people=await response.json();target.innerHTML='<option value="">Select therapist</option>';people.forEach(t=>{const o=document.createElement('option');o.value=t.id;o.textContent=t.name;target.append(o)});return people}
const previousTherapistId=@json((string) old('therapist_id', ''));
async function updateAvailability(restorePreviousTherapist=false){if(mode.value==='advance'){const el=document.getElementById('therapist-select'),msg=document.getElementById('availability-message'),selectedService=service.selectedOptions[0],serviceUnavailable=Boolean(selectedService?.value&&selectedService.disabled);const people=await loadTherapists(el);if(restorePreviousTherapist&&people.some(person=>String(person.id)===previousTherapistId))el.value=previousTherapistId;msg.textContent=serviceUnavailable?'This service is not offered at the selected time, so therapists cannot be booked for this slot. Choose another service or time.':people.length?'Choose a therapist for this slot.':'No therapists are free for this service, date, and time.';msg.classList.remove('hidden')}}
if(mode.value==='advance'&&service.value&&document.getElementById('appointment-date').value&&document.getElementById('appointment-time').value)updateAvailability(true);
document.getElementById('availability-checker-form').addEventListener('submit',async e=>{e.preventDefault();const message=document.getElementById('availability-checker-message'),results=document.getElementById('availability-checker-results'),body=document.getElementById('availability-checker-results-body'),query=new URLSearchParams({service_id:document.getElementById('availability-checker-service').value,appointment_date:document.getElementById('availability-checker-date').value,appointment_time:document.getElementById('availability-checker-time').value});message.textContent='Checking therapist availability...';message.classList.remove('hidden');results.classList.add('hidden');body.replaceChildren();try{const response=await fetch(urls.therapistAvailability+'?'+query,{headers:{Accept:'application/json'}});const data=await response.json();if(!response.ok){throw new Error(Object.values(data.errors||{}).flat().join(' ')||data.message||`Availability check failed (${response.status}).`)}data.forEach(person=>{const row=document.createElement('tr'),name=document.createElement('td'),status=document.createElement('td'),badge=document.createElement('span');name.className='px-4 py-3 font-medium text-ink';name.textContent=person.name;status.className='px-4 py-3';badge.className='inline-flex rounded-full px-2.5 py-1 text-xs font-semibold '+({free:'bg-emerald-100 text-emerald-800',booked:'bg-red-100 text-red-800',unavailable:'bg-gray-100 text-gray-700'}[person.status]||'bg-gray-100 text-gray-700');badge.textContent=person.status_label;status.append(badge);row.append(name,status);body.append(row)});message.textContent=data.length?`${data.length} active therapist${data.length===1?'':'s'} checked.`:'No active therapists found for this slot.';results.classList.toggle('hidden',data.length===0)}catch(error){message.textContent=error instanceof Error?error.message:'Unable to check therapist availability.';console.error(error)}});
document.getElementById('start-button').onclick=async()=>{if(!customerId.value){document.getElementById('customer-required').classList.remove('hidden');search.focus();return}if(!form.reportValidity())return;const combo=service.selectedOptions[0]?.dataset.combo==='true';if(combo&&!document.querySelector('[data-addon]:checked')){document.getElementById('combo-hint').classList.remove('hidden');return}if(mode.value==='advance'){form.requestSubmit();return}updateWalkInTimeMinimum();modal('therapist-modal',true);await refreshWalkInTherapists()};
confirmStart.onclick=async()=>{
    const selected=walkInTherapistList.querySelector('input[name="walkin_therapist_id"]:checked');
    if(!selected)return;
    const startsLater=walkInTime.value>@json($nowTime);
    if(startsLater){
        const appointmentDate=document.getElementById('appointment-date'),appointmentTime=document.getElementById('appointment-time'),appointmentTherapist=document.getElementById('therapist-select');
        appointmentDate.value=@json($today);appointmentTime.value=walkInTime.value;
        const available=await loadTherapists(appointmentTherapist);
        if(!available.some(person=>String(person.id)===selected.value)){walkInMessage.textContent='That therapist is no longer free at the selected time. Choose another therapist or refresh the time.';await refreshWalkInTherapists();return}
        appointmentTherapist.value=selected.value;setMode('appointment');updatePrices();modal('therapist-modal',false);form.requestSubmit();return;
    }
    let input=form.querySelector('input[name="therapist_id"]');
    if(!input){input=document.createElement('input');input.type='hidden';input.name='therapist_id';form.append(input)}
    input.value=selected.value;form.requestSubmit();
};
document.getElementById('print-schedule').onclick=()=>window.print();document.querySelectorAll('[data-close]').forEach(b=>b.onclick=()=>{if(b.dataset.close==='customer-modal'){closeCustomerModal();return}modal(b.dataset.close,false)});document.querySelectorAll('[id$="-modal"]').forEach(el=>el.addEventListener('click',e=>{if(e.target===el){if(el.id==='customer-modal'){closeCustomerModal();return}modal(el.id,false)}}));
const transitions=@json($transitions), labels=@json($statusLabels);
document.querySelectorAll('[data-view]').forEach(button=>button.onclick=async()=>{const row=button.closest('tr'),data=await(await fetch(row.dataset.show)).json();const content=document.getElementById('detail-content');content.replaceChildren();const details=[['Customer',data.customer_name],['Contact',data.contact_number||'—'],['Service',data.service_name],['Therapist',data.therapist_name],['Date',data.date_label],['Time',data.time_label],['Status',data.status_label],['Reserved Price','₱'+Number(data.reserved_price).toFixed(2)]].concat(data.actual_ended_at?[['Ended Early',data.actual_ended_at],['Reason',data.early_end_reason||'Not provided']]:[]);details.forEach(([key,value])=>{const term=document.createElement('dt'),description=document.createElement('dd');term.className='text-ink/60';term.textContent=key;description.className='font-medium';description.textContent=value;content.append(term,description)});const statusForm=document.getElementById('status-form'),select=document.getElementById('status-select');statusForm.action=urls.status.replace('__ID__',row.dataset.id);select.innerHTML='';(transitions[data.status]||[]).forEach(s=>{const o=document.createElement('option');o.value=s;o.textContent=labels[s];select.append(o)});statusForm.classList.toggle('hidden',!select.options.length);const pos=document.getElementById('detail-pos');pos.href=row.dataset.pos;pos.classList.toggle('hidden',!['arrived','in_service','service_finished'].includes(data.status));modal('details-modal',true)});
document.querySelectorAll('[data-end-early]').forEach(button=>button.onclick=()=>{const row=button.closest('tr'),form=document.getElementById('end-early-form');form.action=row.dataset.endEarlyUrl;form.reset();modal('end-early-modal',true)});
document.querySelectorAll('[data-reminder-id]').forEach(button=>button.onclick=()=>document.querySelector(`[data-id="${button.dataset.reminderId}"] [data-view]`)?.click());
let pendingCancelForm=null;
document.querySelectorAll('[data-cancel]').forEach(button=>button.onclick=()=>{pendingCancelForm=button.closest('td').querySelector('[data-cancel-form]');modal('cancel-confirm-modal',true);document.getElementById('confirm-cancel-appointment').focus()});
document.getElementById('confirm-cancel-appointment').onclick=()=>{if(!pendingCancelForm)return;const formToSubmit=pendingCancelForm;pendingCancelForm=null;modal('cancel-confirm-modal',false);formToSubmit.requestSubmit()};
document.getElementById('cancel-confirm-modal').addEventListener('click',event=>{if(event.target.id==='cancel-confirm-modal')pendingCancelForm=null});
document.querySelectorAll('[data-close="cancel-confirm-modal"]').forEach(button=>button.addEventListener('click',()=>{pendingCancelForm=null}));
document.querySelectorAll('[data-edit-button]').forEach(button=>button.onclick=async()=>{
    const row=button.closest('tr'),data=await(await fetch(row.dataset.show)).json(),id=row.dataset.id;
    const form=document.getElementById('edit-form'),dateInput=document.getElementById('edit-date');
    form.action=row.dataset.edit;
    document.getElementById('edit-customer').value=data.customer_id;
    document.getElementById('edit-service').value=data.service_id;
    dateInput.value=data.appointment_date<dateInput.min?dateInput.min:data.appointment_date;
    document.getElementById('edit-time').value=data.appointment_time;
    const attachedAddonIds=(data.addon_ids||[]).map(String);
    document.querySelectorAll('[data-edit-addon]').forEach(box=>{
        box.checked=attachedAddonIds.includes(box.value);
        box.disabled=box.dataset.active!=='true'&&!box.checked;
    });
    await loadTherapists(document.getElementById('edit-therapist'),false,id);
    document.getElementById('edit-therapist').value=data.therapist_id;
    modal('edit-modal',true)
});
['edit-service','edit-date','edit-time'].forEach(id=>document.getElementById(id).addEventListener('change',()=>loadTherapists(document.getElementById('edit-therapist'))));
})();
</script>
@endsection
