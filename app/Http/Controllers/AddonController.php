<?php

namespace App\Http\Controllers;

use App\Http\Requests\Addons\StoreAddonRequest;
use App\Http\Requests\Addons\UpdateAddonRequest;
use App\Models\Addon;
use Illuminate\Http\RedirectResponse;

class AddonController extends Controller
{
    public function store(StoreAddonRequest $request): RedirectResponse
    {
        Addon::create($request->validated());

        return redirect()->route('services')->with('success', 'Add-on added successfully.');
    }

    public function update(UpdateAddonRequest $request, Addon $addon): RedirectResponse
    {
        $addon->update($request->validated());

        return redirect()->route('services')->with('success', 'Add-on updated successfully.');
    }

    public function toggle(Addon $addon): RedirectResponse
    {
        $isActive = ! $addon->is_active;
        $addon->update(['is_active' => $isActive]);

        return redirect()->route('services')
            ->with('success', $isActive ? 'Add-on activated successfully.' : 'Add-on deactivated successfully.');
    }

    public function destroy(Addon $addon): RedirectResponse
    {
        $addon->update(['is_active' => false]);

        return redirect()->route('services')->with('success', 'Add-on deactivated successfully.');
    }
}
