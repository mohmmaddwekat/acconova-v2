<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stocktakes', function (Blueprint $table): void {
            $table->boolean('complete_count')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('stocktakes', function (Blueprint $table): void {
            $table->dropColumn('complete_count');
        });
    }
};
