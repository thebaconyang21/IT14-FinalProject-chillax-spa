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
        Schema::table('appointment_addons', function (Blueprint $table) {
            $table->decimal('addon_price', 10, 2)->nullable();
            $table->boolean('is_included')->default(false);
        });

        DB::table('appointment_addons')
            ->orderBy('appointment_id')
            ->orderBy('addon_id')
            ->get(['appointment_id', 'addon_id'])
            ->each(function (object $appointmentAddon): void {
                $price = DB::table('addons')->where('id', $appointmentAddon->addon_id)->value('price');

                if ($price !== null) {
                    DB::table('appointment_addons')
                        ->where('appointment_id', $appointmentAddon->appointment_id)
                        ->where('addon_id', $appointmentAddon->addon_id)
                        ->update(['addon_price' => $price]);
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('appointment_addons', function (Blueprint $table) {
            $table->dropColumn(['addon_price', 'is_included']);
        });
    }
};
