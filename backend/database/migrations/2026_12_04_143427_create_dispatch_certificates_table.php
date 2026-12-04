<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dispatch_certificates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('number', 40);
            $table->foreignId('financial_document_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('party_id')->nullable();
            $table->string('customer_name');
            $table->date('issued_on');
            $table->json('lines');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['organization_id', 'number']);
            $table->index(['organization_id', 'issued_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dispatch_certificates');
    }
};
