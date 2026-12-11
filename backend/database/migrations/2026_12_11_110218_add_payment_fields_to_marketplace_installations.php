<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marketplace_installations', function (Blueprint $table): void {
            $table->string('payment_method', 10)->nullable()->after('amount_minor');
            $table->string('payment_reference', 120)->nullable()->after('payment_method');
            $table->string('payment_notes', 1000)->nullable()->after('payment_reference');
            $table->string('provider_subscription_id', 120)->nullable()->after('payment_notes');
            $table->timestamp('cancelled_at')->nullable()->after('renews_at');
            $table->index('provider_subscription_id');
        });
    }

    public function down(): void
    {
        Schema::table('marketplace_installations', function (Blueprint $table): void {
            $table->dropIndex(['provider_subscription_id']);
            $table->dropColumn(['payment_method', 'payment_reference', 'payment_notes', 'provider_subscription_id', 'cancelled_at']);
        });
    }
};
