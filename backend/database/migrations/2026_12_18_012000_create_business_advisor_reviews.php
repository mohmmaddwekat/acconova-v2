<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_advisor_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('period_from');
            $table->date('period_to');
            $table->string('focus', 24);
            $table->string('language', 2);
            $table->json('source_manifest');
            $table->longText('encrypted_payload');
            $table->timestamp('created_at');
            $table->index(['organization_id', 'user_id', 'id'], 'advisor_reviews_owner_idx');
        });

        Schema::create('business_advisor_review_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('review_id');
            $table->string('action', 24);
            $table->timestamp('created_at');
            $table->index(['organization_id', 'review_id', 'id'], 'advisor_review_events_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_advisor_review_events');
        Schema::dropIfExists('business_advisor_reviews');
    }
};
