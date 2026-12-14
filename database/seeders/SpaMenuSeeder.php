<?php

namespace Database\Seeders;

use App\Models\Addon;
use App\Models\Service;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

class SpaMenuSeeder extends Seeder
{
    public function run(): void
    {
        $services = [
            ['service_name' => 'Swedish Massage', 'duration' => 60, 'happy_hour_price' => 300, 'regular_price' => 350],
            ['service_name' => 'Combo (Swedish Massage + 1 Add-on)', 'is_combo' => true, 'duration' => 60, 'happy_hour_price' => 400, 'regular_price' => null],
            ['service_name' => 'Therapeutic Massage', 'duration' => 90, 'happy_hour_price' => null, 'regular_price' => 500],
            ['service_name' => 'Foot Massage', 'duration' => 60, 'happy_hour_price' => null, 'regular_price' => 400],
        ];
        $addons = [
            ['addon_name' => 'Ventosa', 'price' => 150],
            ['addon_name' => 'Hot Stone', 'price' => 150],
            ['addon_name' => 'Ear Candle', 'price' => 150],
            ['addon_name' => '30 Minutes Massage', 'price' => 200],
        ];

        // Source: Chillax Spa, Tagum City, "Updated price list", posted Jul 7.
        $hasServiceActiveColumn = Schema::hasColumn('services', 'is_active');
        $hasAddonActiveColumn = Schema::hasColumn('addons', 'is_active');
        $serviceNames = [];
        $addonNames = [];

        foreach ($services as $attributes) {
            $serviceNames[] = $attributes['service_name'];

            if ($hasServiceActiveColumn) {
                $attributes['is_active'] = true;
            }

            $service = Service::withTrashed()->updateOrCreate(
                ['service_name' => $attributes['service_name']],
                $attributes,
            );

            if ($service->trashed()) {
                $service->restore();
            }
        }

        foreach ($addons as $attributes) {
            $addonNames[] = $attributes['addon_name'];

            if ($hasAddonActiveColumn) {
                $attributes['is_active'] = true;
            }

            $addon = Addon::withTrashed()->updateOrCreate(
                ['addon_name' => $attributes['addon_name']],
                $attributes,
            );

            if ($addon->trashed()) {
                $addon->restore();
            }
        }

        if ($hasServiceActiveColumn) {
            Service::withTrashed()
                ->whereNotIn('service_name', $serviceNames)
                ->where(function (Builder $query): void {
                    $query->whereHas('appointments')
                        ->orWhereHas('transactionDetails');
                })
                ->update(['is_active' => false]);
        }

        if ($hasAddonActiveColumn) {
            Addon::withTrashed()
                ->whereNotIn('addon_name', $addonNames)
                ->where(function (Builder $query): void {
                    $query->whereHas('appointments')
                        ->orWhereHas('detailAddons');
                })
                ->update(['is_active' => false]);
        }
    }
}
