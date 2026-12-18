<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('procurement_tender_mail_settings', function (Blueprint $table): void {
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->primary('organization_id');
            $table->boolean('enabled')->default(false);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('procurement_tender_mail_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('tender_id');
            $table->unsignedBigInteger('invitation_id');
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 16);
            $table->string('status', 24);
            $table->timestamps();
            $table->index(['organization_id', 'invitation_id', 'created_at'], 'tender_mail_attempt_invitation_idx');
            $table->index(['organization_id', 'created_at'], 'tender_mail_attempt_org_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('procurement_tender_mail_attempts');
        Schema::dropIfExists('procurement_tender_mail_settings');
    }
};
