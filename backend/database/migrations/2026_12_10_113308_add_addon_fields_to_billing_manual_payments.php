<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A manual payment can pay for an add-on (extra seats, storage) instead of the plan itself. */
    public function up(): void
    {
        Schema::table('billing_manual_payments', function (Blueprint $table): void {
            $table->string('addon_key', 80)->nullable()->after('billing_interval');
            $table->unsignedInteger('addon_quantity')->nullable()->after('addon_key');
        });
    }

    public function down(): void
    {
        Schema::table('billing_manual_payments', function (Blueprint $table): void {
            $table->dropColumn(['addon_key', 'addon_quantity']);
        });
    }
};
