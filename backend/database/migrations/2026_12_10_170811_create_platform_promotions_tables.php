<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_promotions', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 120);
            $table->string('type', 10)->default('percent');
            $table->unsignedBigInteger('value');
            $table->string('currency', 3)->nullable();
            $table->json('plan_keys')->nullable();
            $table->string('billing_interval', 10)->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->unsignedInteger('max_redemptions')->nullable();
            $table->boolean('active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('platform_promotion_redemptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('platform_promotion_id')->constrained('platform_promotions')->cascadeOnDelete();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('billing_manual_payment_id')->nullable()->constrained('billing_manual_payments')->cascadeOnDelete();
            $table->unsignedBigInteger('discount_minor');
            $table->string('currency', 3);
            $table->timestamps();

            $table->unique(['platform_promotion_id', 'organization_id'], 'promo_redemption_once_per_org');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_promotion_redemptions');
        Schema::dropIfExists('platform_promotions');
    }
};
