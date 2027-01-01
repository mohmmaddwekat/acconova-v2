<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('factory_profit_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users');
            $table->date('start_date');
            $table->date('end_date');
            $table->string('currency', 3);
            $table->json('snapshot');
            $table->timestamp('created_at');
            $table->index(['organization_id', 'start_date', 'end_date'], 'factory_review_period');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('factory_profit_reviews');
    }
};
