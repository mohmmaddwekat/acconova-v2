<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('procurement_tender_offer_documents', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->foreign('organization_id', 'tender_offer_doc_org_fk')->references('id')->on('organizations')->cascadeOnDelete();
            $table->foreignId('tender_id')->constrained('procurement_tenders')->cascadeOnDelete();
            $table->unsignedBigInteger('invitation_id');
            $table->foreign('invitation_id', 'tender_offer_doc_invite_fk')->references('id')->on('procurement_tender_invitations')->cascadeOnDelete();
            $table->unsignedInteger('size');
            $table->longText('ciphertext');
            $table->timestamp('created_at');
            $table->unique('invitation_id', 'tender_offer_doc_invite_unique');
            $table->index(['organization_id', 'tender_id'], 'tender_offer_doc_org_tender_idx');
        });

        Schema::create('procurement_tender_offer_document_accesses', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->foreign('organization_id', 'tender_offer_access_org_fk')->references('id')->on('organizations')->cascadeOnDelete();
            $table->unsignedBigInteger('document_id');
            $table->foreign('document_id', 'tender_offer_doc_access_fk')->references('id')->on('procurement_tender_offer_documents')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');
            $table->index(['organization_id', 'document_id'], 'tender_offer_doc_access_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('procurement_tender_offer_document_accesses');
        Schema::dropIfExists('procurement_tender_offer_documents');
    }
};
