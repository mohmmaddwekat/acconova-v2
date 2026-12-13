<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Remembers which workspace already had a tool's free trial, so uninstalling and reinstalling cannot restart it. */
    public function up(): void
    {
        Schema::create('marketplace_trial_uses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('marketplace_tool_id')->constrained('marketplace_tools')->cascadeOnDelete();
            $table->timestamp('started_at');

            $table->unique(['organization_id', 'marketplace_tool_id'], 'marketplace_one_trial_per_workspace');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_trial_uses');
    }
};
