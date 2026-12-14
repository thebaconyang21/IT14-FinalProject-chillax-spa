<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('transaction_details', function (Blueprint $table) {
            $table->string('service_name_snapshot')->nullable();
        });

        Schema::table('detail_addons', function (Blueprint $table) {
            $table->string('addon_name_snapshot')->nullable();
        });

        DB::table('transaction_details')
            ->orderBy('id')
            ->get(['id', 'service_id'])
            ->each(function (object $detail): void {
                $serviceName = DB::table('services')->where('id', $detail->service_id)->value('service_name');

                if ($serviceName !== null) {
                    DB::table('transaction_details')
                        ->where('id', $detail->id)
                        ->update(['service_name_snapshot' => $serviceName]);
                }
            });

        DB::table('detail_addons')
            ->orderBy('id')
            ->get(['id', 'addon_id'])
            ->each(function (object $detailAddon): void {
                $addonName = DB::table('addons')->where('id', $detailAddon->addon_id)->value('addon_name');

                if ($addonName !== null) {
                    DB::table('detail_addons')
                        ->where('id', $detailAddon->id)
                        ->update(['addon_name_snapshot' => $addonName]);
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('detail_addons', function (Blueprint $table) {
            $table->dropColumn('addon_name_snapshot');
        });

        Schema::table('transaction_details', function (Blueprint $table) {
            $table->dropColumn('service_name_snapshot');
        });
    }
};
