<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_receipt_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trade_document_line_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event_kind', 24);
            $table->decimal('previous_quantity', 18, 4);
            $table->decimal('new_quantity', 18, 4);
            $table->decimal('quantity_delta', 18, 4);
            $table->date('received_on')->nullable();
            $table->date('expected_on_snapshot')->nullable();
            $table->string('quality_result', 24)->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at');
            $table->index(['organization_id', 'received_on'], 'purchase_receipt_org_date_idx');
            $table->index(['organization_id', 'trade_document_line_id'], 'purchase_receipt_org_line_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_receipt_events');
    }
};
