<?php

namespace App\Http\Controllers;

use App\Models\Addon;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Therapist;
use App\Services\AppointmentScheduler;
use App\Services\EndAppointmentEarlyAction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AppointmentController extends Controller
{
    public function __construct(private AppointmentScheduler $scheduler) {}

    public function index(Request $request): View
    {
        $validated = $request->validate([
            'date' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'status' => ['sometimes', 'nullable', Rule::in(['all', 'upcoming', 'pending', 'confirmed', 'arrived', 'in_service', 'service_finished', 'completed', 'cancelled'])],
            'search' => ['sometimes', 'nullable', 'string'],
            'service_id' => ['sometimes', 'nullable', 'integer', 'exists:services,id'],
        ]);
        $now = Carbon::now('Asia/Manila');
        $today = $now->toDateString();
        $date = $validated['date'] ?? $today;
        $status = ($validated['status'] ?? '') ?: 'all';
        $search = trim($validated['search'] ?? '');
        $serviceId = $validated['service_id'] ?? '';

        $appointments = Appointment::query()
            ->where('appointment_date', $date)
            ->when($status === 'upcoming', fn (Builder $query) => $query->whereIn('appointment_status', ['pending', 'confirmed']))
            ->when(! in_array($status, ['all', 'upcoming'], true), fn (Builder $query) => $query->where('appointment_status', $status))
            ->when($serviceId !== '', fn (Builder $query) => $query->where('service_id', $serviceId))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->whereHas('customer', function (Builder $customerQuery) use ($search): void {
                    $customerQuery->where('customer_name', 'like', '%'.$search.'%');
                });
            })
            ->with(['customer', 'service', 'therapist'])
            ->when($request->integer('highlight') > 0 || (int) session('highlight_appointment_id') > 0, function (Builder $query) use ($request): void {
                $highlightId = $request->integer('highlight') ?: (int) session('highlight_appointment_id');
                $query->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$highlightId]);
            })
            ->orderBy('appointment_time')
            ->orderBy('id')
            ->paginate(10)
            ->withQueryString();

        $upcomingReminder = Appointment::query()
            ->where('appointment_date', $now->toDateString())
            ->whereIn('appointment_status', ['pending', 'confirmed'])
            ->where('appointment_time', '>', $now->format('H:i:s'))
            ->with(['customer', 'service', 'therapist'])
            ->orderBy('appointment_time')
            ->first();
        $minutesUntilReminder = null;

        if ($upcomingReminder !== null) {
            $reminderTime = Carbon::parse($now->toDateString().' '.$upcomingReminder->appointment_time, 'Asia/Manila');
            $minutesUntilReminder = max(0, (int) ceil(($reminderTime->timestamp - $now->timestamp) / 60));
        }

        $customers = Customer::query()->orderBy('customer_name')->get(['id', 'customer_name', 'contact_number']);
        $services = Service::query()->active()->orderBy('service_name')->get();
        $therapists = Therapist::query()->active()->orderBy('therapist_name')->get();
        $addons = Addon::query()->orderBy('addon_name')->get();

        return view('appointments', compact(
            'appointments',
            'customers',
            'services',
            'therapists',
            'addons',
            'date',
            'today',
            'status',
            'search',
            'serviceId',
            'upcomingReminder',
            'minutesUntilReminder',
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $appointmentType = $request->input('appointment_type', 'advance');
        $rules = $this->appointmentRules();

        if ($appointmentType === 'walk_in') {
            unset($rules['appointment_date'], $rules['appointment_time']);
        }

        $validated = $request->validate([
            ...$rules,
            'appointment_type' => ['sometimes', 'required', Rule::in(['advance', 'walk_in'])],
            'addon_ids' => ['sometimes', 'array'],
            'addon_ids.*' => ['integer', Rule::exists('addons', 'id')->where('is_active', true)],
        ], $this->appointmentMessages());
        $appointmentType = $validated['appointment_type'] ?? 'advance';
        $service = Service::query()->active()->findOrFail($validated['service_id']);
        $therapist = Therapist::query()->active()->findOrFail($validated['therapist_id']);
        $addonIds = array_values(array_unique(array_map('intval', $validated['addon_ids'] ?? [])));

        if ($service->is_combo && $addonIds === []) {
            throw ValidationException::withMessages([
                'addon_ids' => 'Select at least one add-on for the combo service.',
            ]);
        }

        return DB::transaction(function () use ($validated, $service, $therapist, $appointmentType, $addonIds): RedirectResponse {
            $lockedTherapist = Therapist::query()
                ->active()
                ->whereKey($therapist->id)
                ->lockForUpdate()
                ->firstOrFail();
            $selectedAddons = Addon::query()
                ->active()
                ->whereIn('id', $addonIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($selectedAddons->count() !== count($addonIds)) {
                throw ValidationException::withMessages([
                    'addon_ids' => 'One or more selected add-ons are no longer available.',
                ]);
            }

            $addonSyncData = [];
            $includedAddonId = $service->is_combo
                ? ($addonIds[0] ?? null)
                : null;
            foreach ($addonIds as $addonId) {
                $addonSyncData[$addonId] = [
                    'addon_price' => (float) $selectedAddons->get($addonId)->price,
                    'is_included' => $addonId === $includedAddonId,
                ];
            }

            $customer = $this->customerFromValidatedInput($validated);
            if ($appointmentType === 'walk_in') {
                $now = Carbon::now('Asia/Manila');
                $appointmentDate = $now->toDateString();
                $appointmentTime = $now->format('H:i:s');
                $reservedPrice = $this->assertWalkInIsAvailable(
                    $service,
                    $lockedTherapist,
                    $appointmentDate,
                    $appointmentTime,
                    $now,
                    $addonIds,
                );
                $appointmentStatus = 'in_service';
            } else {
                $appointmentDate = $validated['appointment_date'];
                $appointmentTime = $validated['appointment_time'];
                $reservedPrice = $this->assertSlotIsAvailable(
                    $service,
                    $lockedTherapist,
                    $appointmentDate,
                    $appointmentTime,
                );
                $appointmentStatus = 'pending';
            }

            $appointment = Appointment::create([
                'customer_id' => $customer->id,
                'therapist_id' => $lockedTherapist->id,
                'service_id' => $service->id,
                'user_id' => auth()->id(),
                'appointment_date' => $appointmentDate,
                'appointment_time' => $appointmentTime,
                'appointment_type' => $appointmentType,
                'reserved_price' => $reservedPrice,
                'appointment_status' => $appointmentStatus,
            ]);
            $appointment->addons()->sync($addonSyncData);

            if ($appointmentType === 'walk_in') {
                $lockedTherapist->update(['availability_status' => 'in_service']);
            }

            return redirect()
                ->route('appointments', ['date' => $appointmentDate])
                ->with('success', 'Appointment created successfully.')
                ->with('highlight_appointment_id', $appointment->id);
        });
    }

    public function show(Appointment $appointment): JsonResponse
    {
        $appointment->load(['customer', 'service', 'therapist', 'addons']);
        $appointmentDate = Carbon::parse($appointment->appointment_date);
        $appointmentStart = Carbon::parse($appointment->appointment_date.' '.$appointment->appointment_time);
        $isReturningCustomer = $appointment->customer->transactions()
            ->where('payment_status', 'paid')
            ->exists();
        $statusLabels = [
            'pending' => 'Pending',
            'confirmed' => 'Confirmed',
            'arrived' => 'Arrived',
            'in_service' => 'In Service',
            'service_finished' => 'Service Finished',
            'completed' => 'Completed',
            'cancelled' => 'Cancelled',
        ];

        return response()->json([
            'id' => $appointment->id,
            'customer_id' => $appointment->customer_id,
            'service_id' => $appointment->service_id,
            'therapist_id' => $appointment->therapist_id,
            'customer_name' => $appointment->customer->customer_name,
            'contact_number' => $appointment->customer->contact_number,
            'is_returning_customer' => $isReturningCustomer,
            'customer_type' => $isReturningCustomer ? 'Returning Customer' : 'New Customer',
            'appointment_date' => $appointmentDate->toDateString(),
            'date_label' => $appointmentDate->format('M j, Y (D)'),
            'appointment_time' => Carbon::parse($appointment->appointment_time)->format('H:i'),
            'time_label' => $appointmentStart->format('g:i A'),
            'end_time' => $this->scheduler->endTime(
                $appointment->service,
                $appointmentDate->toDateString(),
                Carbon::parse($appointment->appointment_time)->format('H:i'),
            )->format('g:i A'),
            'service_name' => $appointment->service->service_name,
            'service_duration' => (int) $appointment->service->duration,
            'therapist_name' => $appointment->therapist->therapist_name,
            'addon_ids' => $appointment->addons->modelKeys(),
            'status' => $appointment->appointment_status,
            'status_label' => $statusLabels[$appointment->appointment_status],
            'actual_ended_at' => $appointment->actual_ended_at?->format('g:i A'),
            'early_end_reason' => $appointment->early_end_reason,
            'reserved_price' => (float) $appointment->reserved_price,
        ]);
    }

    public function update(Request $request, Appointment $appointment): RedirectResponse
    {
        $validated = $request->validate([
            ...$this->appointmentRules(),
            'addon_ids' => ['sometimes', 'array'],
            'addon_ids.*' => ['integer', Rule::exists('addons', 'id')],
        ], $this->appointmentMessages());
        $addonIds = array_values(array_unique(array_map('intval', $validated['addon_ids'] ?? [])));

        $updated = DB::transaction(function () use ($validated, $appointment, $addonIds): bool {
            $lockedAppointment = Appointment::query()
                ->with('addons')
                ->lockForUpdate()
                ->findOrFail($appointment->id);

            if (! in_array($lockedAppointment->appointment_status, ['pending', 'confirmed'], true)) {
                return false;
            }

            $lockedTherapist = Therapist::query()
                ->active()
                ->whereKey($validated['therapist_id'])
                ->lockForUpdate()
                ->firstOrFail();
            $service = Service::query()->active()->findOrFail($validated['service_id']);
            if ($service->is_combo && $addonIds === []) {
                throw ValidationException::withMessages([
                    'addon_ids' => 'Select at least one add-on for the combo service.',
                ]);
            }

            $existingAddonIds = $lockedAppointment->addons->modelKeys();
            $selectedAddons = Addon::withTrashed()
                ->whereIn('id', $addonIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            $includedAddonId = null;
            if ($service->is_combo) {
                foreach ($addonIds as $addonId) {
                    if ($lockedAppointment->addons->firstWhere('id', $addonId)?->pivot->is_included) {
                        $includedAddonId = $addonId;
                        break;
                    }
                }

                $includedAddonId ??= $addonIds[0] ?? null;
            }

            $addonSyncData = [];
            foreach ($addonIds as $addonId) {
                $addon = $selectedAddons->get($addonId);
                $existingAddon = $lockedAppointment->addons->firstWhere('id', $addonId);
                if ($addon === null || (! $addon->is_active && ! in_array($addonId, $existingAddonIds, true))) {
                    throw ValidationException::withMessages([
                        'addon_ids' => 'Select active add-ons or keep add-ons already attached to this appointment.',
                    ]);
                }

                $addonSyncData[$addonId] = [
                    'addon_price' => (float) ($addon->is_active
                        ? $addon->price
                        : ($existingAddon?->pivot->addon_price ?? $addon->price)),
                    'is_included' => $addonId === $includedAddonId,
                ];
            }

            $customer = $this->customerFromValidatedInput($validated);
            $reservedPrice = $this->assertSlotIsAvailable(
                $service,
                $lockedTherapist,
                $validated['appointment_date'],
                $validated['appointment_time'],
                $lockedAppointment->id,
            );

            $lockedAppointment->update([
                'customer_id' => $customer->id,
                'therapist_id' => $lockedTherapist->id,
                'service_id' => $service->id,
                'appointment_date' => $validated['appointment_date'],
                'appointment_time' => $validated['appointment_time'],
                'reserved_price' => $reservedPrice,
            ]);
            $lockedAppointment->addons()->sync($addonSyncData);

            return true;
        });

        if (! $updated) {
            return back()->with('error', 'This appointment can no longer be edited.');
        }

        return redirect()
            ->route('appointments', ['date' => $validated['appointment_date']])
            ->with('success', 'Appointment updated successfully.');
    }

    public function updateStatus(Request $request, Appointment $appointment): RedirectResponse
    {
        $requestedStatus = $request->input('status');
        $allowedStatuses = ['pending', 'confirmed', 'arrived', 'in_service', 'completed', 'cancelled'];

        if (! is_string($requestedStatus) || ! in_array($requestedStatus, $allowedStatuses, true)) {
            return back()->with('error', 'Invalid status change.');
        }

        $appointmentDate = DB::transaction(function () use ($appointment, $requestedStatus): ?string {
            $lockedAppointment = Appointment::query()
                ->lockForUpdate()
                ->findOrFail($appointment->id);
            $transitions = [
                'pending' => ['confirmed', 'cancelled'],
                'confirmed' => ['arrived', 'cancelled'],
                'arrived' => ['in_service', 'cancelled'],
                'in_service' => ['cancelled'],
                'service_finished' => [],
                'completed' => [],
                'cancelled' => [],
            ];

            if (! in_array($requestedStatus, $transitions[$lockedAppointment->appointment_status] ?? [], true)) {
                return null;
            }

            $therapist = Therapist::query()
                ->whereKey($lockedAppointment->therapist_id)
                ->lockForUpdate()
                ->firstOrFail();
            $previousStatus = $lockedAppointment->appointment_status;
            $lockedAppointment->update(['appointment_status' => $requestedStatus]);

            if ($requestedStatus === 'in_service') {
                $therapist->update(['availability_status' => 'in_service']);
            } elseif ($previousStatus === 'in_service'
                && in_array($requestedStatus, ['completed', 'cancelled'], true)
                && $therapist->availability_status === 'in_service') {
                $therapist->update(['availability_status' => 'available']);
            }

            return $lockedAppointment->appointment_date;
        });

        if ($appointmentDate === null) {
            return back()->with('error', 'Invalid status change.');
        }

        return redirect()
            ->route('appointments', ['date' => $appointmentDate])
            ->with('success', 'Appointment status updated successfully.');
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
        $waiveCharge = (bool) ($validated['waive_charge'] ?? false);

        $appointmentDate = $endAppointmentEarly->handle(
            $appointment,
            $validated['early_end_reason'] ?? null,
            $waiveCharge,
        );

        if ($appointmentDate === null) {
            return back()->with('error', 'Only unpaid arrived or in-service appointments can be ended early.');
        }

        return redirect()
            ->route('appointments', ['date' => $appointmentDate])
            ->with(
                'success',
                $waiveCharge
                    ? 'Session cancelled and charge waived. The therapist is available again.'
                    : 'Session ended early. The full reserved price still applies, and the therapist is available again.',
            );
    }

    public function availableTherapists(Request $request): JsonResponse
    {
        $appointmentType = $request->input('appointment_type', 'advance');
        $rules = [
            'service_id' => ['required', 'integer', 'exists:services,id'],
            'appointment_type' => ['sometimes', 'required', Rule::in(['advance', 'walk_in'])],
            'appointment_id' => ['nullable', 'integer', 'exists:appointments,id'],
        ];

        if ($appointmentType !== 'walk_in') {
            $rules['appointment_date'] = ['required', 'date_format:Y-m-d'];
            $rules['appointment_time'] = ['required', 'date_format:H:i'];
        }

        $validated = $request->validate($rules);
        $appointmentType = $validated['appointment_type'] ?? 'advance';
        $service = Service::query()->active()->findOrFail($validated['service_id']);

        if ($appointmentType === 'walk_in') {
            $now = Carbon::now('Asia/Manila');
            $appointmentDate = $now->toDateString();
            $appointmentTime = $now->format('H:i:s');

            if (! $this->isWithinOperatingHours($service, $appointmentDate, $appointmentTime)) {
                return response()->json([]);
            }

            $therapists = $this->scheduler->availableTherapists(
                $service,
                $appointmentDate,
                $appointmentTime,
            )->reject(fn (Therapist $therapist): bool => in_array(
                $therapist->availability_status,
                ['off_duty', 'in_service'],
                true,
            ))->values();

            return response()->json(
                $therapists->map(fn (Therapist $therapist): array => [
                    'id' => $therapist->id,
                    'name' => $therapist->therapist_name,
                ])->values()
            );
        }
        $appointmentDate = $validated['appointment_date'];
        $appointmentTime = $validated['appointment_time'];
        $appointmentStart = Carbon::parse($appointmentDate.' '.$appointmentTime, 'Asia/Manila');

        if ($appointmentStart->lt(Carbon::now('Asia/Manila'))
            || ! $this->isWithinOperatingHours($service, $appointmentDate, $appointmentTime)) {
            return response()->json([]);
        }

        $therapists = $this->scheduler->availableTherapists(
            $service,
            $appointmentDate,
            $appointmentTime,
            isset($validated['appointment_id']) ? (int) $validated['appointment_id'] : null,
        );

        return response()->json(
            $therapists->map(fn (Therapist $therapist): array => [
                'id' => $therapist->id,
                'name' => $therapist->therapist_name,
            ])->values()
        );
    }

    private function isWithinOperatingHours(Service $service, string $date, string $time): bool
    {
        $start = Carbon::parse($date.' '.$time);
        $end = $this->scheduler->endTime($service, $date, $time);
        $openingTime = (string) config('spa.operating_hours.start');
        $closingTime = Carbon::parse($date.' '.config('spa.operating_hours.end'));

        return $start->format('H:i') >= $openingTime
            && $end->lte($closingTime)
            && $this->scheduler->priceFor($service, $date, $time) !== null;
    }

    public function therapistAvailability(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'service_id' => ['required', 'integer', 'exists:services,id'],
            'appointment_date' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:'.Carbon::now('Asia/Manila')->toDateString(),
            ],
            'appointment_time' => ['required', 'date_format:H:i'],
            'include_current_status' => ['sometimes', 'boolean'],
        ]);
        $service = Service::query()->active()->findOrFail($validated['service_id']);
        $date = $validated['appointment_date'];
        $start = Carbon::parse($date.' '.$validated['appointment_time']);
        $end = $this->scheduler->endTime($service, $date, $validated['appointment_time']);
        $labels = [
            'free' => 'Free',
            'booked' => 'Booked',
            'unavailable' => 'Unavailable',
        ];
        $therapists = Therapist::query()
            ->active()
            ->with([
                'schedules' => static function (HasMany $query) use ($date): void {
                    $query->whereDate('schedule_date', $date);
                },
                'appointments' => static function (HasMany $query) use ($date): void {
                    $query->whereDate('appointment_date', $date)
                        ->where('appointment_status', '!=', 'cancelled')
                        ->with('service');
                },
            ])
            ->orderBy('therapist_name')
            ->get();

        $slotCanBeBooked = $start->format('H:i') >= Carbon::now('Asia/Manila')->format('H:i')
            && $this->isWithinOperatingHours($service, $date, $validated['appointment_time']);
        $includeCurrentStatus = (bool) ($validated['include_current_status'] ?? false);

        return response()->json(
            $therapists->map(function (Therapist $therapist) use ($date, $start, $end, $labels, $slotCanBeBooked, $includeCurrentStatus): array {
                $status = $slotCanBeBooked
                    ? $this->scheduler->availabilityStatus($therapist, $date, $start, $end)
                    : 'unavailable';
                $inServiceEnd = $therapist->appointments
                    ->where('appointment_status', 'in_service')
                    ->map(function (Appointment $appointment): Carbon {
                        $appointmentStart = Carbon::parse(
                            Carbon::parse($appointment->appointment_date)->toDateString().' '.$appointment->appointment_time,
                            'Asia/Manila',
                        );

                        return $appointment->actual_ended_at?->copy()->timezone('Asia/Manila')
                            ?? $appointmentStart->addMinutes((int) $appointment->service->duration);
                    })
                    ->filter(fn (Carbon $availableAt): bool => $availableAt->gt(Carbon::now('Asia/Manila')))
                    ->sortBy(fn (Carbon $availableAt): int => $availableAt->getTimestamp())
                    ->last();
                $currentStatusLabels = [
                    'available' => 'Available',
                    'in_service' => 'In Service',
                    'off_duty' => 'Off Duty',
                ];

                $availability = [
                    'id' => $therapist->id,
                    'name' => $therapist->therapist_name,
                    'status' => $status,
                    'status_label' => $labels[$status],
                ];

                if ($includeCurrentStatus) {
                    $availability['current_status_label'] = $currentStatusLabels[$therapist->availability_status] ?? 'Unavailable';
                    $availability['in_service_until'] = $therapist->availability_status === 'in_service' && $inServiceEnd !== null
                        ? $inServiceEnd->format('g:i A')
                        : null;
                    $availability['slot_reason'] = match (true) {
                        ! $slotCanBeBooked => 'Outside operating hours or service not offered at this time.',
                        $status === 'booked' => 'Booked at the selected time.',
                        $status === 'unavailable' => 'Not scheduled for the full service at this time.',
                        default => 'Free at the selected time.',
                    };
                }

                return $availability;
            })->values()
        );
    }

    /**
     * @return array<string, array<int, string|object>>
     */
    private function appointmentRules(): array
    {
        return [
            'customer_id' => ['required_without:new_customer_name', 'integer', Rule::exists('customers', 'id')->whereNull('deleted_at')],
            'new_customer_name' => ['required_without:customer_id', 'string', 'max:100'],
            'new_customer_contact' => ['nullable', 'string', Rule::regex('/^(09|\+639)\d{9}$/')],
            'service_id' => ['required', 'integer', Rule::exists('services', 'id')->where('is_active', true)],
            'therapist_id' => ['required', 'integer', Rule::exists('therapists', 'id')->where('is_active', true)],
            'appointment_date' => [
                'required',
                'date',
                'after_or_equal:'.Carbon::now('Asia/Manila')->toDateString(),
            ],
            'appointment_time' => ['required', 'date_format:H:i'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function appointmentMessages(): array
    {
        return [
            'new_customer_contact.regex' => 'Enter a valid PH mobile number, e.g. 09171234567.',
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function customerFromValidatedInput(array $validated): Customer
    {
        if (filled($validated['new_customer_name'] ?? null)) {
            return Customer::create([
                'customer_name' => $validated['new_customer_name'],
                'contact_number' => $validated['new_customer_contact'] ?? null,
            ]);
        }

        return Customer::query()->findOrFail($validated['customer_id']);
    }

    private function assertSlotIsAvailable(
        Service $service,
        Therapist $therapist,
        string $date,
        string $time,
        ?int $ignoreAppointmentId = null,
    ): float {
        $start = Carbon::parse($date.' '.$time);
        $end = $this->scheduler->endTime($service, $date, $time);

        if (Carbon::parse($date.' '.$time, 'Asia/Manila')->lt(Carbon::now('Asia/Manila'))) {
            throw ValidationException::withMessages([
                'appointment_time' => 'The appointment date and time cannot be in the past.',
            ]);
        }

        $openingTime = (string) config('spa.operating_hours.start');
        $closingTime = (string) config('spa.operating_hours.end');
        $openingTimeLabel = Carbon::createFromFormat('H:i', $openingTime)->format('g:i A');
        $closingTimeLabel = Carbon::createFromFormat('H:i', $closingTime)->format('g:i A');

        if ($start->format('H:i') < $openingTime) {
            throw ValidationException::withMessages([
                'appointment_time' => "Appointments must start at or after {$openingTimeLabel}.",
            ]);
        }

        if ($end->gt(Carbon::parse($date.' '.$closingTime))) {
            throw ValidationException::withMessages([
                'appointment_time' => "Appointments must end by {$closingTimeLabel}.",
            ]);
        }

        $price = $this->scheduler->priceFor($service, $date, $time);

        if ($price === null) {
            throw ValidationException::withMessages([
                'service_id' => "{$service->service_name} is not offered at this time.",
            ]);
        }

        if ($date === Carbon::now('Asia/Manila')->toDateString()
            && $therapist->availability_status === 'off_duty') {
            throw ValidationException::withMessages([
                'therapist_id' => 'This therapist is not available at the selected date and time.',
            ]);
        }

        if (! $this->scheduler->therapistIsFree($therapist, $date, $start, $end, $ignoreAppointmentId)) {
            throw ValidationException::withMessages([
                'therapist_id' => 'This therapist is not available at the selected date and time.',
            ]);
        }

        return $price;
    }

    /**
     * @param  array<int, int>  $addonIds
     */
    private function assertWalkInIsAvailable(
        Service $service,
        Therapist $therapist,
        string $date,
        string $time,
        Carbon $now,
        array $addonIds,
    ): float {
        $openingTime = (string) config('spa.operating_hours.start');

        if ($now->format('H:i') < $openingTime) {
            throw ValidationException::withMessages([
                'appointment_time' => 'Walk-in appointments are available from '.Carbon::createFromFormat('H:i', $openingTime, 'Asia/Manila')->format('g:i A').'.',
            ]);
        }

        $start = Carbon::parse($date.' '.$time);
        $end = $this->scheduler->endTime($service, $date, $time);
        $closingTime = Carbon::parse($date.' '.config('spa.operating_hours.end'));

        if ($end->gt($closingTime)) {
            throw ValidationException::withMessages([
                'appointment_time' => 'The service must end by '.$closingTime->format('g:i A').'.',
            ]);
        }

        $price = $this->scheduler->priceFor($service, $date, $now->format('H:i'));

        if ($price === null) {
            throw ValidationException::withMessages([
                'service_id' => "{$service->service_name} is not offered at this time.",
            ]);
        }

        if ($service->is_combo && $addonIds === []) {
            throw ValidationException::withMessages([
                'addon_ids' => 'Select at least one add-on for the combo service.',
            ]);
        }

        if ($therapist->availability_status === 'off_duty'
            || ! $this->scheduler->therapistIsFree($therapist, $date, $start, $end)) {
            throw ValidationException::withMessages([
                'therapist_id' => 'This therapist is not available for a walk-in appointment.',
            ]);
        }

        return $price;
    }
}
