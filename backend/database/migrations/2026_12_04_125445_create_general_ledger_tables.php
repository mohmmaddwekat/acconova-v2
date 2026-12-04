<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledger_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('source_type', 32);
            $table->unsignedBigInteger('source_id');
            $table->string('event', 100);
            $table->date('entry_date');
            $table->string('currency', 3);
            $table->string('reference');
            $table->timestamps();
            $table->unique(['organization_id', 'source_type', 'source_id', 'event'], 'ledger_source_event_unique');
            $table->index(['organization_id', 'currency', 'entry_date'], 'ledger_report_range');
        });

        Schema::create('ledger_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('entry_id')->constrained('ledger_entries')->cascadeOnDelete();
            $table->string('account_code', 12);
            $table->unsignedBigInteger('party_id')->nullable();
            $table->decimal('debit', 20, 4)->default(0);
            $table->decimal('credit', 20, 4)->default(0);
            $table->index(['account_code', 'entry_id']);
        });

        Schema::create('accounting_periods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->date('month');
            $table->boolean('closed')->default(false);
            $table->unique(['organization_id', 'month']);
        });

        Schema::create('accounting_period_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('period_id')->constrained('accounting_periods')->cascadeOnDelete();
            $table->unsignedBigInteger('user_id');
            $table->string('action', 12);
            $table->string('reason', 500)->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_period_events');
        Schema::dropIfExists('accounting_periods');
        Schema::dropIfExists('ledger_lines');
        Schema::dropIfExists('ledger_entries');
    }
};
