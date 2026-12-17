<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('procurement_contracts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tender_id')->nullable()->constrained('procurement_tenders')->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained('parties')->restrictOnDelete();
            $table->string('number', 80);
            $table->string('title', 180);
            $table->string('reference', 120)->nullable();
            $table->string('currency', 3);
            $table->decimal('value', 18, 4);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedSmallInteger('notice_days')->default(30);
            $table->string('status', 24)->default('draft');
            $table->text('notes')->nullable();
            $table->text('status_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('status_changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('status_changed_at')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'number'], 'proc_contract_org_number_uq');
            $table->unique(['organization_id', 'tender_id'], 'proc_contract_org_tender_uq');
            $table->index(['organization_id', 'status', 'ends_on'], 'proc_contract_org_status_idx');
        });

        Schema::create('procurement_contract_obligations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contract_id')->constrained('procurement_contracts')->cascadeOnDelete();
            $table->string('title', 180);
            $table->date('due_on');
            $table->string('status', 24)->default('pending');
            $table->text('resolution')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'contract_id', 'status'], 'proc_obligation_org_contract_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('procurement_contract_obligations');
        Schema::dropIfExists('procurement_contracts');
    }
};
