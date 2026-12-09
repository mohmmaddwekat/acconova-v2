<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_settlement_confirmations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cash_movement_id')->constrained('cash_movements')->cascadeOnDelete();
            $table->unsignedBigInteger('paired_movement_id')->nullable();
            $table->date('settled_on');
            $table->string('destination', 16);
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->timestamp('voided_at')->nullable();
            $table->unsignedBigInteger('voided_by')->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'cash_movement_id'], 'cash_settlement_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_settlement_confirmations');
    }
};
