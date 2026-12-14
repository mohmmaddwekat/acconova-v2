<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_movements', function (Blueprint $table): void {
            $table->date('check_returned_on')->nullable();
            $table->string('check_return_reason', 1000)->nullable();
            $table->index(['organization_id', 'check_returned_on'], 'cash_cheque_return_date_index');
        });
    }

    public function down(): void
    {
        Schema::table('cash_movements', function (Blueprint $table): void {
            $table->dropIndex('cash_cheque_return_date_index');
            $table->dropColumn(['check_returned_on', 'check_return_reason']);
        });
    }
};
