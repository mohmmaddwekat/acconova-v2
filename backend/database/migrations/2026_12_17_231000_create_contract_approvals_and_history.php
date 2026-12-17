<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('procurement_contract_policies', function (Blueprint $table): void {
            $table->foreignId('organization_id')->primary()->constrained()->cascadeOnDelete();
            $table->boolean('activation_required')->default(false);
            $table->timestamps();
        });

        Schema::create('procurement_contract_approvals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contract_id')->constrained('procurement_contracts')->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('request_reason');
            $table->text('review_reason')->nullable();
            $table->string('status', 24)->default('pending');
            $table->timestamps();
            $table->index(['organization_id', 'contract_id', 'status'], 'proc_ctr_approval_org_idx');
        });

        Schema::create('procurement_contract_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contract_id')->nullable()->constrained('procurement_contracts')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event', 48);
            $table->json('details');
            $table->timestamp('created_at');
            $table->index(['organization_id', 'contract_id', 'id'], 'proc_ctr_event_org_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('procurement_contract_events');
        Schema::dropIfExists('procurement_contract_approvals');
        Schema::dropIfExists('procurement_contract_policies');
    }
};
