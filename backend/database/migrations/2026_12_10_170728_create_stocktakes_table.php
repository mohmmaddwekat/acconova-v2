<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stocktakes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained()->nullOnDelete();
            $table->date('count_date');
            $table->string('status', 16)->default('draft');
            $table->text('note')->nullable();
            $table->decimal('system_value', 18, 4)->nullable();
            $table->decimal('counted_value', 18, 4)->nullable();
            $table->decimal('difference_value', 18, 4)->nullable();
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'status', 'warehouse_id'], 'stocktakes_scope_lookup');
        });

        Schema::create('stocktake_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stocktake_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained()->cascadeOnDelete();
            $table->decimal('system_quantity', 18, 4)->default(0);
            $table->decimal('counted_quantity', 18, 4)->nullable();
            $table->decimal('unit_cost', 18, 4)->default(0);
            $table->unsignedBigInteger('stock_movement_id')->nullable();
            $table->timestamps();
            $table->unique(['stocktake_id', 'product_id', 'warehouse_id'], 'stocktake_lines_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stocktake_lines');
        Schema::dropIfExists('stocktakes');
    }
};
