<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Transaction;
use App\Services\CustomerImporter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerController extends Controller
{
    public function index(Request $request): View
    {
        return $this->customerManagementPage($request, false);
    }

    public function importForm(Request $request): View
    {
        return $this->customerManagementPage($request, true);
    }

    private function customerManagementPage(Request $request, bool $openImportModal): View
    {
        $search = $request->query('search');
        $search = is_string($search) ? trim($search) : '';
        $paidTransactions = static fn (Builder $query): Builder => $query->where('payment_status', 'paid');

        $customers = Customer::query()
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('customer_name', 'like', '%'.$search.'%')
                        ->orWhere('contact_number', 'like', '%'.$search.'%');
                });
            })
            ->withCount(['transactions as total_visits' => $paidTransactions])
            ->withMax(['transactions as last_visit' => $paidTransactions], 'transaction_date')
            ->orderBy('customer_name')
            ->paginate(10)
            ->withQueryString();

        $importResult = session('import_result');

        return view('customers', compact('customers', 'search', 'importResult', 'openImportModal'));
    }

    public function import(Request $request, CustomerImporter $importer): RedirectResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'extensions:csv,txt', 'max:2048'],
        ], [
            'file.required' => 'Choose a CSV or TXT file to import.',
            'file.file' => 'The customer import must be a valid file.',
            'file.mimes' => 'The customer import must be a CSV or TXT file.',
            'file.extensions' => 'The customer import must use a .csv or .txt file extension.',
            'file.max' => 'The customer import file must not exceed 2 MB.',
        ]);

        try {
            $result = $importer->import($validated['file']);
        } catch (InvalidArgumentException $exception) {
            return redirect()->route('customers')->with('error', $exception->getMessage());
        }

        return redirect()->route('customers')->with('import_result', $result);
    }

    public function template(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['customer_name', 'contact_number'], ',', '"', '');
            fputcsv($output, ['Maria Santos', '09171234567'], ',', '"', '');
            fputcsv($output, ['Juan Dela Cruz', '09181234567'], ',', '"', '');
            fputcsv($output, ['Ana Reyes', '+639191234567'], ',', '"', '');
            fclose($output);
        }, 'customers-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'customer_name' => ['required', 'string', 'max:100'],
            'contact_number' => [
                'nullable',
                'string',
                Rule::regex('/^(09|\+639)\d{9}$/'),
                Rule::unique('customers', 'contact_number'),
            ],
        ], [
            'contact_number.regex' => 'Enter a valid PH mobile number, e.g. 09171234567.',
        ]);

        $customer = Customer::create($validated);

        if ($request->expectsJson()) {
            return response()->json([
                'id' => $customer->id,
                'name' => $customer->customer_name,
                'contact' => $customer->contact_number,
            ], 201);
        }

        return redirect()->route('customers')->with('success', 'Customer added successfully.');
    }

    public function search(Request $request): JsonResponse
    {
        $search = $request->query('q');
        $search = is_string($search) ? trim($search) : '';

        if ($search === '') {
            return response()->json([]);
        }

        $customers = Customer::query()
            ->where(function (Builder $query) use ($search): void {
                $query->where('customer_name', 'like', '%'.$search.'%')
                    ->orWhere('contact_number', 'like', '%'.$search.'%');
            })
            ->orderBy('customer_name')
            ->orderBy('id')
            ->limit(5)
            ->get(['id', 'customer_name', 'contact_number'])
            ->map(fn (Customer $customer): array => [
                'id' => $customer->id,
                'name' => $customer->customer_name,
                'contact' => $customer->contact_number,
            ])
            ->values();

        return response()->json($customers);
    }

    public function update(Request $request, Customer $customer): RedirectResponse
    {
        $validated = $request->validate([
            'customer_name' => ['required', 'string', 'max:100'],
            'contact_number' => [
                'nullable',
                'string',
                Rule::regex('/^(09|\+639)\d{9}$/'),
                Rule::unique('customers', 'contact_number')->ignore($customer),
            ],
        ], [
            'contact_number.regex' => 'Enter a valid PH mobile number, e.g. 09171234567.',
        ]);

        $customer->update($validated);

        return redirect()->route('customers')->with('success', 'Customer updated successfully.');
    }

    public function show(Customer $customer): JsonResponse
    {
        $paidTransactions = static fn (Builder $query): Builder => $query->where('payment_status', 'paid');
        $customer = Customer::query()
            ->whereKey($customer->getKey())
            ->withCount(['transactions as total_visits' => $paidTransactions])
            ->withMax(['transactions as last_visit' => $paidTransactions], 'transaction_date')
            ->with([
                'appointments' => static function (HasMany $query): void {
                    $query->with(['service:id,service_name', 'therapist:id,therapist_name'])
                        ->orderByDesc('appointment_date')
                        ->orderByDesc('appointment_time')
                        ->limit(10);
                },
                'transactions' => static function (HasMany $query): void {
                    $query->where('payment_status', 'paid')
                        ->latest('transaction_date')
                        ->limit(10);
                },
            ])
            ->firstOrFail();

        return response()->json([
            'customer' => [
                'id' => $customer->id,
                'customer_name' => $customer->customer_name,
                'contact_number' => $customer->contact_number,
            ],
            'total_visits' => $customer->total_visits,
            'last_visit' => $customer->last_visit === null
                ? null
                : Carbon::parse($customer->last_visit)->format('M j, Y'),
            'appointments' => $customer->appointments->map(
                fn (Appointment $appointment): array => [
                    'date' => Carbon::parse($appointment->appointment_date)->format('M j, Y'),
                    'time' => Carbon::parse($appointment->appointment_time)->format('g:i A'),
                    'service_name' => $appointment->service->service_name,
                    'therapist_name' => $appointment->therapist->therapist_name,
                    'status' => $appointment->appointment_status,
                ]
            )->values(),
            'transactions' => $customer->transactions->map(
                fn (Transaction $transaction): array => [
                    'date' => Carbon::parse($transaction->transaction_date)->format('M j, Y'),
                    'total_amount' => $transaction->total_amount,
                    'payment_method' => $transaction->payment_method,
                ]
            )->values(),
        ]);
    }

    public function destroy(Customer $customer): RedirectResponse
    {
        if ($customer->appointments()->exists() || $customer->transactions()->exists()) {
            return redirect()->route('customers')
                ->with('error', 'This customer has existing records and cannot be deleted.');
        }

        $customer->delete();

        return redirect()->route('customers')->with('success', 'Customer deleted successfully.');
    }
}
