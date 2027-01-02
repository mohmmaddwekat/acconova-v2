<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_cost_corrections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users');
            $table->string('reference', 80);
            $table->string('fingerprint', 64);
            $table->date('document_date');
            $table->string('currency', 3);
            $table->string('document_number')->nullable();
            $table->decimal('quantity', 22, 8);
            $table->string('unit')->nullable();
            $table->decimal('unit_cost', 20, 8)->nullable();
            $table->string('reason', 1000);
            $table->timestamp('created_at');
            $table->index(['organization_id', 'document_date', 'currency'], 'report_cost_period');
            $table->index(['organization_id', 'reference', 'id'], 'report_cost_history');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_cost_corrections');
    }
};
