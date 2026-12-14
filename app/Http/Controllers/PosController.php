<?php

namespace App\Http\Controllers;

use App\Models\Addon;
use App\Models\Appointment;
use App\Models\Commission;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Therapist;
use App\Models\Transaction;
use App\Services\AppointmentScheduler;
use App\Services\PosCalculator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PosController extends Controller
{
    public function index(Request $request, AppointmentScheduler $scheduler): View|RedirectResponse
    {
        $appointment = null;
        if ($request->filled('appointment')) {
            $appointment = Appointment::query()->with(['customer', 'service', 'therapist', 'transaction', 'addons'])
                ->find($request->integer('appointment'));
            if (! $appointment) {
                return redirect()->route('appointments')->with('error', 'This appointment was cancelled.');
            }
            if ($appointment->transaction) {
                return redirect()->route('appointments')->with('error', 'This appointment is already paid.');
            }
            if (in_array($appointment->appointment_status, ['pending', 'confirmed'], true)) {
                return redirect()->route('appointments')->with('error', 'Mark the appointment as Arrived first.');
            }
            if (! in_array($appointment->appointment_status, ['arrived', 'in_service', 'service_finished'], true)) {
                $message = $appointment->appointment_status === 'cancelled' ? 'This appointment was cancelled.' : 'Mark the appointment as Arrived first.';

                return redirect()->route('appointments')->with('error', $message);
            }

            $oldInput = $request->session()->getOldInput();
            if (! array_key_exists('lines', $oldInput)) {
                $oldInput['lines'] = [[
                    'service_id' => $appointment->service_id,
                    'therapist_id' => $appointment->therapist_id,
                    'addons' => $appointment->addons->modelKeys(),
                ]];
                $request->session()->flashInput($oldInput);
            }
        }

        $now = Carbon::now('Asia/Manila');
        $happyStart = (string) config('spa.happy_hour.start');
        $happyEnd = (string) config('spa.happy_hour.end');
        $readyAppointments = Appointment::query()
            ->whereIn('appointment_status', ['arrived', 'in_service', 'service_finished'])
            ->whereDoesntHave('transaction')
            ->with(['customer', 'service', 'therapist', 'addons:id'])
            ->orderBy('appointment_date')
            ->orderBy('appointment_time')
            ->get();
        $services = Service::query()
            ->active()
            ->when($appointment !== null || $readyAppointments->isNotEmpty(), function (Builder $query) use ($appointment, $readyAppointments): void {
                if ($appointment !== null) {
                    $query->orWhereKey($appointment->service_id);
                }

                if ($readyAppointments->isNotEmpty()) {
                    $query->orWhereIn('id', $readyAppointments->pluck('service_id'));
                }
            })
            ->orderBy('service_name')
            ->get()
            ->map(function (Service $service) use ($scheduler, $now): Service {
                $service->current_price = $scheduler->priceFor($service, $now->toDateString(), $now->format('H:i'));

                return $service;
            });
        $posAppointments = $readyAppointments->map(fn (Appointment $readyAppointment): array => [
            'id' => $readyAppointment->id,
            'customer_id' => $readyAppointment->customer_id,
            'service_id' => $readyAppointment->service_id,
            'service_name' => $readyAppointment->service->service_name,
            'therapist_id' => $readyAppointment->therapist_id,
            'therapist_name' => $readyAppointment->therapist->therapist_name,
            'appointment_date' => $readyAppointment->appointment_date,
            'appointment_time' => substr($readyAppointment->appointment_time, 0, 5),
            'reserved_price' => (float) $readyAppointment->reserved_price,
            'addon_ids' => $readyAppointment->addons->modelKeys(),
            'addon_prices' => $readyAppointment->addons
                ->filter(fn (Addon $addon): bool => $addon->pivot->addon_price !== null)
                ->mapWithKeys(fn (Addon $addon): array => [$addon->id => (float) $addon->pivot->addon_price])
                ->all(),
            'included_addon_ids' => $readyAppointment->addons
                ->filter(fn (Addon $addon): bool => (bool) $addon->pivot->is_included)
                ->modelKeys(),
        ])->values();

        return view('pos', [
            'customers' => Customer::query()->orderBy('customer_name')->get(),
            'services' => $services,
            'addons' => Addon::query()
                ->where(function (Builder $query) use ($readyAppointments): void {
                    $query->active();

                    if ($readyAppointments->isNotEmpty()) {
                        $query->orWhereIn('id', $readyAppointments->flatMap(
                            fn (Appointment $readyAppointment) => $readyAppointment->addons->modelKeys(),
                        )->unique());
                    }
                })
                ->orderBy('addon_name')
                ->get(),
            'therapists' => Therapist::query()
                ->where(function (Builder $query) use ($readyAppointments): void {
                    $query->active()->where('availability_status', 'available');

                    if ($readyAppointments->isNotEmpty()) {
                        $query->orWhereIn('id', $readyAppointments->pluck('therapist_id'));
                    }
                })
                ->orderBy('therapist_name')
                ->get(),
            'appointment' => $appointment,
            'readyAppointments' => $readyAppointments,
            'posAppointments' => $posAppointments,
            'happyHourActive' => $scheduler->isHappyHour($now->toDateString(), $now->format('H:i')),
            'happyHourStart' => Carbon::createFromFormat('H:i', $happyStart, 'Asia/Manila')->format('g:i A'),
            'happyHourEnd' => Carbon::createFromFormat('H:i', $happyEnd, 'Asia/Manila')->format('g:i A'),
        ]);
    }

    public function store(Request $request, PosCalculator $calculator): RedirectResponse
    {
        $newCustomerName = $request->input('new_customer_name');
        $newCustomerContact = $request->input('new_customer_contact');

        if (is_string($newCustomerName)) {
            $request->merge(['new_customer_name' => trim($newCustomerName)]);
        }

        if (is_string($newCustomerContact)) {
            $request->merge([
                'new_customer_contact' => preg_replace('/[\s()-]/', '', $newCustomerContact),
            ]);
        }

        $validated = $request->validate([
            'appointment_id' => ['nullable', 'integer', 'exists:appointments,id'],
            'customer_id' => [
                'required_without:new_customer_name',
                'nullable',
                'integer',
                'exists:customers,id',
                'prohibits:new_customer_name,new_customer_contact',
            ],
            'new_customer_name' => [
                'required_without:customer_id',
                'nullable',
                'string',
                'max:100',
                'prohibits:customer_id',
            ],
            'new_customer_contact' => [
                'nullable',
                'string',
                'max:30',
                Rule::regex('/^(09|\+639)\d{9}$/'),
                Rule::unique('customers', 'contact_number')->withoutTrashed(),
            ],
            'payment_method' => ['required', 'in:cash,ecash'],
            'amount_paid' => ['required', 'numeric', 'decimal:0,2', 'min:0'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.service_id' => ['required', 'integer', 'exists:services,id'],
            'lines.*.therapist_id' => ['required', 'integer', 'exists:therapists,id'],
            'lines.*.addons' => ['nullable', 'array'],
            'lines.*.addons.*' => ['integer', 'exists:addons,id'],
        ], [
            'new_customer_contact.regex' => 'Enter a valid PH mobile number, e.g. 09171234567.',
            'customer_id.prohibits' => 'Choose an existing customer or enter a new customer, not both.',
            'new_customer_name.prohibits' => 'Choose an existing customer or enter a new customer, not both.',
        ]);

        try {
            $transaction = DB::transaction(function () use ($validated, $calculator): Transaction {
                $appointment = null;
                if (! empty($validated['appointment_id'])) {
                    $appointment = Appointment::query()->lockForUpdate()->findOrFail($validated['appointment_id']);
                    if ($appointment->transaction()->exists()) {
                        throw ValidationException::withMessages(['appointment_id' => 'This appointment is already paid.']);
                    }
                    if (! in_array($appointment->appointment_status, ['arrived', 'in_service', 'service_finished'], true)) {
                        throw ValidationException::withMessages(['appointment_id' => 'Mark the appointment as Arrived first.']);
                    }
                    if (count($validated['lines']) !== 1) {
                        throw ValidationException::withMessages(['lines' => 'An appointment payment must contain its reserved service only.']);
                    }
                    $appointment->load('addons');
                }

                $customer = isset($validated['new_customer_name'])
                    ? Customer::create(['customer_name' => $validated['new_customer_name'], 'contact_number' => $validated['new_customer_contact'] ?? null])
                    : Customer::query()->findOrFail($validated['customer_id']);
                if ($appointment && (int) $customer->id !== (int) $appointment->customer_id) {
                    throw ValidationException::withMessages(['customer_id' => 'The customer must match the appointment.']);
                }

                $now = Carbon::now('Asia/Manila');
                $lineData = [];
                $total = 0.0;
                $appointmentAddonIds = $appointment?->addons->modelKeys() ?? [];
                $appointmentAddonPrices = [];
                $appointmentIncludedAddonIds = [];
                foreach ($appointment?->addons ?? [] as $appointmentAddon) {
                    if ($appointmentAddon->pivot->addon_price !== null) {
                        $appointmentAddonPrices[$appointmentAddon->id] = (float) $appointmentAddon->pivot->addon_price;
                    }

                    if ($appointmentAddon->pivot->is_included) {
                        $appointmentIncludedAddonIds[] = (int) $appointmentAddon->id;
                    }
                }

                foreach (array_values($validated['lines']) as $line) {
                    $service = $appointment
                        ? Service::query()->findOrFail($appointment->service_id)
                        : Service::query()->active()->findOrFail($line['service_id']);
                    $therapistId = $appointment ? (int) $appointment->therapist_id : (int) $line['therapist_id'];
                    if ($appointment && ((int) $line['service_id'] !== (int) $appointment->service_id || (int) $line['therapist_id'] !== $therapistId)) {
                        throw ValidationException::withMessages(['lines' => 'The service and therapist must match the appointment.']);
                    }
                    $therapistQuery = Therapist::query()->whereKey($therapistId);
                    if (! $appointment) {
                        $therapistQuery->active();
                    }
                    $therapist = $therapistQuery->lockForUpdate()->firstOrFail();
                    if (! $appointment) {
                        if ($therapist->availability_status === 'off_duty') {
                            throw ValidationException::withMessages(['lines' => "{$therapist->therapist_name} is off duty."]);
                        }
                        $end = $now->copy()->addMinutes((int) $service->duration);
                        $overlap = $therapist->appointments()
                            ->where('appointment_status', '!=', 'cancelled')
                            ->with('service')
                            ->get()
                            ->contains(function (Appointment $existing) use ($now, $end): bool {
                                $existingStart = Carbon::parse($existing->appointment_date.' '.$existing->appointment_time, 'Asia/Manila');
                                $existingEnd = $existing->actual_ended_at
                                    ?? $existingStart->copy()->addMinutes((int) $existing->service->duration);

                                return $existingStart->lt($end) && $existingEnd->gt($now);
                            });
                        if ($overlap) {
                            throw ValidationException::withMessages(['lines' => "{$therapist->therapist_name} has an overlapping appointment."]);
                        }
                    }
                    $calculated = $calculator->calculate(
                        $service,
                        array_map('intval', $line['addons'] ?? []),
                        $appointment !== null,
                        $now->toDateString(),
                        $now->format('H:i'),
                        $appointment ? (float) $appointment->reserved_price : null,
                        $appointmentAddonPrices,
                        $appointmentAddonIds,
                        $appointmentIncludedAddonIds,
                    );
                    $lineData[] = ['service' => $service, 'therapist' => $therapist, ...$calculated];
                    $total += $calculated['subtotal'];
                }

                $total = round($total, 2);
                $paid = round((float) $validated['amount_paid'], 2);
                if ($paid < $total) {
                    throw ValidationException::withMessages(['amount_paid' => 'Amount paid is less than the total.']);
                }
                if ($validated['payment_method'] === 'ecash' && $paid !== $total) {
                    throw ValidationException::withMessages(['amount_paid' => 'E-cash amount paid must equal the total.']);
                }
                $change = $validated['payment_method'] === 'cash' ? round($paid - $total, 2) : 0.0;

                $transaction = Transaction::create([
                    'customer_id' => $customer->id,
                    'appointment_id' => $appointment?->id,
                    'user_id' => auth()->id(),
                    'transaction_date' => now(),
                    'total_amount' => $total,
                    'amount_paid' => $paid,
                    'change_amount' => $change,
                    'payment_method' => $validated['payment_method'],
                    'payment_status' => 'paid',
                ]);

                foreach ($lineData as $line) {
                    $detail = $transaction->details()->create([
                        'service_id' => $line['service']->id,
                        'service_name_snapshot' => $line['service']->service_name,
                        'therapist_id' => $line['therapist']->id,
                        'service_price' => $line['service_price'],
                        'quantity' => 1,
                        'subtotal' => $line['subtotal'],
                    ]);
                    foreach ($line['addons'] as $addonLine) {
                        $detail->addons()->create([
                            'addon_id' => $addonLine['addon']->id,
                            'addon_name_snapshot' => $addonLine['addon']->addon_name,
                            'addon_price' => $addonLine['price'],
                        ]);
                    }
                    Commission::create([
                        'therapist_id' => $line['therapist']->id,
                        'transaction_detail_id' => $detail->id,
                        'commission_amount' => $line['commission'],
                        'commission_date' => today(),
                    ]);
                }
                if ($appointment) {
                    $appointment->update(['appointment_status' => 'completed']);
                    $therapist = Therapist::query()->find($appointment->therapist_id);
                    if ($therapist?->availability_status === 'in_service') {
                        $therapist->update(['availability_status' => 'available']);
                    }
                }

                return $transaction;
            });
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            report($exception);

            return back()->withInput()->withErrors(['pos' => 'The payment could not be processed. Please review the details and try again.']);
        }

        return redirect()->route('pos.receipt', $transaction);
    }

    public function receipt(Transaction $transaction): View
    {
        $transaction->load(['customer', 'user', 'details.service', 'details.therapist', 'details.addons.addon']);

        return view('pos-receipt', compact('transaction'));
    }
}
