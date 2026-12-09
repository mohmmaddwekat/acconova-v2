<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_savings_groups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('currency', 3);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->date('payout_on')->nullable();
            $table->decimal('installment', 18, 2);
            $table->unsignedInteger('installments');
            $table->decimal('expected_payout', 18, 2);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('finance_savings_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('group_id')->constrained('finance_savings_groups')->restrictOnDelete();
            $table->string('currency', 3);
            $table->string('kind', 20);
            $table->date('occurred_on');
            $table->decimal('amount', 18, 2);
            $table->string('method', 24);
            $table->string('reference', 120)->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('replaces_id')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('voided_by')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'currency', 'occurred_on'], 'finance_savings_entries_period');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_savings_entries');
        Schema::dropIfExists('finance_savings_groups');
    }
};
