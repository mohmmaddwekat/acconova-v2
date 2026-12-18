<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('procurement_tender_policies', function (Blueprint $table): void {
            $table->foreignId('organization_id')->primary()->constrained()->cascadeOnDelete();
            $table->boolean('publish_required')->default(false);
            $table->boolean('award_required')->default(false);
            $table->timestamps();
        });

        Schema::create('procurement_tender_approvals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tender_id')->constrained('procurement_tenders')->cascadeOnDelete();
            $table->foreignId('invitation_id')->nullable()->constrained('procurement_tender_invitations')->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 16);
            $table->string('status', 24)->default('pending');
            $table->text('request_reason');
            $table->text('review_reason')->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'tender_id', 'status'], 'proc_tender_approval_org_idx');
        });

        Schema::create('procurement_tender_policy_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('previous_publish_required');
            $table->boolean('previous_award_required');
            $table->boolean('publish_required');
            $table->boolean('award_required');
            $table->text('reason');
            $table->timestamp('created_at');
            $table->index(['organization_id', 'id'], 'proc_tender_policy_event_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('procurement_tender_policy_events');
        Schema::dropIfExists('procurement_tender_approvals');
        Schema::dropIfExists('procurement_tender_policies');
    }
};
