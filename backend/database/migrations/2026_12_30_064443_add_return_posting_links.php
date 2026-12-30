<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('return_requests', function (Blueprint $table): void {
            $table->uuid('posting_key')->nullable();
            $table->unique(['organization_id', 'posting_key'], 'returns_posting_key');
            $table->date('posted_on')->nullable();
        });
        Schema::table('party_adjustments', function (Blueprint $table): void {
            $table->unsignedBigInteger('return_request_id')->nullable()->unique();
            $table->json('return_breakdown')->nullable();
        });
        Schema::table('cash_movements', function (Blueprint $table): void {
            $table->uuid('refund_key')->nullable();
            $table->unique(['organization_id', 'refund_key'], 'cash_refund_key');
            $table->unsignedBigInteger('refund_of_id')->nullable()->index();
            $table->unsignedBigInteger('refund_document_id')->nullable()->index();
            $table->decimal('refunded_advance', 18, 4)->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('cash_movements', function (Blueprint $table): void {
            $table->dropUnique('cash_refund_key');
            $table->dropIndex(['refund_of_id']);
            $table->dropIndex(['refund_document_id']);
            $table->dropColumn(['refund_key', 'refund_of_id', 'refund_document_id', 'refunded_advance']);
        });
        Schema::table('party_adjustments', function (Blueprint $table): void {
            $table->dropUnique(['return_request_id']);
            $table->dropColumn(['return_request_id', 'return_breakdown']);
        });
        Schema::table('return_requests', function (Blueprint $table): void {
            $table->dropUnique('returns_posting_key');
            $table->dropColumn(['posting_key', 'posted_on']);
        });
    }
};
