<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marketplace_tools', function (Blueprint $table): void {
            $table->string('access', 10)->default('everyone')->after('visibility');
        });

        Schema::create('marketplace_tool_access', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('marketplace_tool_id')->constrained('marketplace_tools')->cascadeOnDelete();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['marketplace_tool_id', 'organization_id'], 'marketplace_tool_access_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_tool_access');

        Schema::table('marketplace_tools', function (Blueprint $table): void {
            $table->dropColumn('access');
        });
    }
};
