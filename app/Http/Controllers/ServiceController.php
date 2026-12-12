<?php

namespace App\Http\Controllers;

use App\Http\Requests\Services\StoreServiceRequest;
use App\Http\Requests\Services\UpdateServiceRequest;
use App\Models\Addon;
use App\Models\Service;
use App\Services\AppointmentScheduler;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class ServiceController extends Controller
{
    public function __construct(private AppointmentScheduler $scheduler) {}

    public function index(): View
    {
        $services = Service::query()->orderBy('service_name')->get();
        $now = Carbon::now('Asia/Manila');

        foreach ($services as $service) {
            $service->setAttribute(
                'current_price',
                $this->scheduler->priceFor($service, $now->toDateString(), $now->format('H:i')),
            );
        }

        return view('services', [
            'services' => $services,
            'addons' => Addon::query()->orderBy('addon_name')->get(),
        ]);
    }

    public function store(StoreServiceRequest $request): RedirectResponse
    {
        Service::create($request->validated());

        return redirect()->route('services')->with('success', 'Service added successfully.');
    }

    public function update(UpdateServiceRequest $request, Service $service): RedirectResponse
    {
        $service->update($request->validated());

        return redirect()->route('services')->with('success', 'Service updated successfully.');
    }

    public function toggle(Service $service): RedirectResponse
    {
        $isActive = ! $service->is_active;
        $service->update(['is_active' => $isActive]);

        return redirect()->route('services')
            ->with('success', $isActive ? 'Service activated successfully.' : 'Service deactivated successfully.');
    }

    public function destroy(Service $service): RedirectResponse
    {
        $service->update(['is_active' => false]);

        return redirect()->route('services')->with('success', 'Service deactivated successfully.');
    }
}
