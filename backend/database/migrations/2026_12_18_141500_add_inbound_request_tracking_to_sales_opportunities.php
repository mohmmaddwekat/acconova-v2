<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_opportunities', function (Blueprint $table): void {
            // Existing monetary opportunities have no currency provenance.
            // Leave them unknown; do not backfill with today's currency.
            $table->char('currency', 3)->nullable();
            $table->string('request_kind', 3)->nullable();
            $table->string('external_reference', 180)->nullable();
            $table->date('received_on')->nullable();
            $table->date('response_due_on')->nullable();
            $table->date('submitted_on')->nullable();
            $table->date('outcome_on')->nullable();
            $table->index(['organization_id', 'request_kind', 'received_on'], 'sales_opp_org_request_received_idx');
            $table->index(['organization_id', 'response_due_on'], 'sales_opp_org_response_due_idx');
        });
    }

    public function down(): void
    {
        Schema::table('sales_opportunities', function (Blueprint $table): void {
            $table->dropIndex('sales_opp_org_request_received_idx');
            $table->dropIndex('sales_opp_org_response_due_idx');
            $table->dropColumn(['currency', 'request_kind', 'external_reference', 'received_on', 'response_due_on', 'submitted_on', 'outcome_on']);
        });
    }
};
