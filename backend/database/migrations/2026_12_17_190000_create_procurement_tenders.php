<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('procurement_tenders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requisition_id')->nullable()->constrained('purchase_requisitions')->nullOnDelete();
            $table->string('number', 80);
            $table->string('type', 3);
            $table->string('title', 180);
            $table->text('requirements');
            $table->string('currency', 3);
            $table->decimal('budget', 18, 4)->nullable();
            $table->date('deadline');
            $table->string('status', 24)->default('draft');
            $table->boolean('sealed')->default(true);
            $table->json('items');
            $table->json('weights');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('awarded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('winning_invitation_id')->nullable();
            $table->text('award_reason')->nullable();
            $table->foreignId('purchase_order_id')->nullable()->constrained('trade_documents')->nullOnDelete();
            $table->timestamps();
            $table->unique(['organization_id', 'number'], 'tender_org_number_uq');
            $table->index(['organization_id', 'status'], 'tender_org_status_idx');
        });

        Schema::create('procurement_tender_invitations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tender_id')->constrained('procurement_tenders')->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained('parties')->restrictOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->json('proposal')->nullable();
            $table->decimal('total', 18, 4)->nullable();
            $table->json('scores')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
            $table->unique(['tender_id', 'supplier_id'], 'tender_supplier_uq');
            $table->index(['organization_id', 'tender_id'], 'tender_inv_org_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('procurement_tender_invitations');
        Schema::dropIfExists('procurement_tenders');
    }
};
