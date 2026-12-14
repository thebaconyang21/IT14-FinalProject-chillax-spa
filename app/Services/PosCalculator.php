<?php

namespace App\Services;

use App\Models\Addon;
use App\Models\Service;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class PosCalculator
{
    /**
     * @param  array<int, float>  $appointmentAddonPrices
     * @param  list<int>  $appointmentAddonIds
     * @param  list<int>  $appointmentIncludedAddonIds
     * @return array{service_price: float, addons: Collection<int, array{addon: Addon, price: float}>, subtotal: float, commission: float}
     */
    public function calculate(
        Service $service,
        array $addonIds,
        bool $appointmentLine,
        string $date,
        string $time,
        ?float $reservedPrice = null,
        array $appointmentAddonPrices = [],
        array $appointmentAddonIds = [],
        array $appointmentIncludedAddonIds = [],
    ): array {
        if ($appointmentLine) {
            $servicePrice = (float) $reservedPrice;
        } else {
            $servicePrice = app(AppointmentScheduler::class)->priceFor($service, $date, $time);
            if ($servicePrice === null) {
                throw ValidationException::withMessages(['lines' => "{$service->service_name} is not offered at this time."]);
            }
        }

        $uniqueAddonIds = array_values(array_unique(array_map('intval', $addonIds)));
        $addonsQuery = Addon::query()->whereIn('id', $uniqueAddonIds);
        if ($appointmentAddonIds === []) {
            $addonsQuery->active();
        } else {
            $addonsQuery->where(fn ($query) => $query->active()->orWhereIn('id', $appointmentAddonIds));
        }

        $addons = $addonsQuery->get()->keyBy('id');
        if ($addons->count() !== count($uniqueAddonIds)) {
            throw ValidationException::withMessages(['lines' => 'One or more selected add-ons are invalid.']);
        }

        $isCombo = $service->is_combo;
        if ($isCombo && $addons->isEmpty()) {
            throw ValidationException::withMessages(['lines' => 'Select at least one add-on for the combo service.']);
        }

        $includedAddonId = null;
        if ($isCombo) {
            foreach ($appointmentIncludedAddonIds as $appointmentIncludedAddonId) {
                if (in_array($appointmentIncludedAddonId, $uniqueAddonIds, true)) {
                    $includedAddonId = $appointmentIncludedAddonId;
                    break;
                }
            }

            $includedAddonId ??= $uniqueAddonIds[0] ?? null;
        }

        $pricedAddons = collect();
        $addonTotal = 0.0;
        foreach ($uniqueAddonIds as $id) {
            $addon = $addons->get($id);
            $price = $id === $includedAddonId
                ? 0.0
                : (float) ($appointmentAddonPrices[$id] ?? $addon->price);
            $pricedAddons->push(['addon' => $addon, 'price' => round($price, 2)]);
            $addonTotal += $price;
        }

        $subtotal = round($servicePrice + $addonTotal, 2);

        return [
            'service_price' => round($servicePrice, 2),
            'addons' => $pricedAddons,
            'subtotal' => $subtotal,
            'commission' => round($subtotal * (float) config('spa.commission_split.therapist'), 2),
        ];
    }
}
