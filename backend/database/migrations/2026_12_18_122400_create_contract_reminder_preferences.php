<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('procurement_contract_reminder_preferences', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->foreign('organization_id', 'proc_contract_remind_org_fk')->references('id')->on('organizations')->cascadeOnDelete();
            $table->unsignedBigInteger('membership_id');
            $table->foreign('membership_id', 'proc_contract_remind_member_fk')->references('id')->on('memberships')->cascadeOnDelete();
            $table->boolean('enabled')->default(false);
            $table->unsignedTinyInteger('obligation_days')->default(7);
            $table->timestamps();
            $table->unique('membership_id', 'proc_contract_remind_member_unique');
            $table->index(['organization_id', 'enabled'], 'proc_contract_remind_org_enabled');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('procurement_contract_reminder_preferences');
    }
};
