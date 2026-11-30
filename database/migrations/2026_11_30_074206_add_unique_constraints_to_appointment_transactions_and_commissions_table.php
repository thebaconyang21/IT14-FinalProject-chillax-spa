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
        $connection = Schema::getConnection();
        if ($connection->getDriverName() === 'sqlsrv') {
            $connection->statement('CREATE UNIQUE INDEX transactions_appointment_id_unique ON transactions (appointment_id) WHERE appointment_id IS NOT NULL');
        } else {
            Schema::table('transactions', function (Blueprint $table) {
                $table->unique('appointment_id', 'transactions_appointment_id_unique');
            });
        }

        Schema::table('commissions', function (Blueprint $table) {
            $table->unique('transaction_detail_id', 'commissions_transaction_detail_id_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('commissions', function (Blueprint $table) {
            $table->dropUnique('commissions_transaction_detail_id_unique');
        });

        $connection = Schema::getConnection();
        if ($connection->getDriverName() === 'sqlsrv') {
            $connection->statement('DROP INDEX transactions_appointment_id_unique ON transactions');
        } else {
            Schema::table('transactions', function (Blueprint $table) {
                $table->dropUnique('transactions_appointment_id_unique');
            });
        }
    }
};
