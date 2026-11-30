<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table): void {
            $table->boolean('is_active')->default(true);
        });

        Schema::table('addons', function (Blueprint $table): void {
            $table->boolean('is_active')->default(true);
        });

        Schema::table('therapists', function (Blueprint $table): void {
            $table->boolean('is_active')->default(true);
        });

        Schema::table('customers', function (Blueprint $table): void {
            $table->softDeletes();
        });

        Schema::table('therapist_schedules', function (Blueprint $table): void {
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('services', function (Blueprint $table): void {
            $table->dropColumn('is_active');
        });

        Schema::table('addons', function (Blueprint $table): void {
            $table->dropColumn('is_active');
        });

        Schema::table('therapists', function (Blueprint $table): void {
            $table->dropColumn('is_active');
        });

        Schema::table('customers', function (Blueprint $table): void {
            $table->dropSoftDeletes();
        });

        Schema::table('therapist_schedules', function (Blueprint $table): void {
            $table->dropSoftDeletes();
        });
    }
};
