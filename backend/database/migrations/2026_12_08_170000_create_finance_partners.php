<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_partners', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->decimal('ownership_percent', 7, 4)->default(0);
            $table->decimal('profit_percent', 7, 4)->default(0);
            $table->timestamps();
        });

        Schema::create('finance_partner_distributions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->date('period_from');
            $table->date('period_to');
            $table->date('occurred_on');
            $table->decimal('amount', 18, 2);
            $table->string('currency', 3);
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('voided_by')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->timestamps();
        });

        Schema::create('finance_partner_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('partner_id')->constrained('finance_partners')->restrictOnDelete();
            $table->unsignedBigInteger('distribution_id')->nullable();
            $table->unsignedBigInteger('replaces_id')->nullable();
            $table->string('kind', 32);
            $table->date('occurred_on');
            $table->decimal('amount', 18, 2);
            $table->string('currency', 3);
            $table->string('method', 24)->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('voided_by')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'currency', 'occurred_on'], 'finance_partner_entries_period');
            $table->index('distribution_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_partner_entries');
        Schema::dropIfExists('finance_partner_distributions');
        Schema::dropIfExists('finance_partners');
    }
};
