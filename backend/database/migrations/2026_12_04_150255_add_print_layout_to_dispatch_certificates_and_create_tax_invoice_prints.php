<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dispatch_certificates', function (Blueprint $table): void {
            $table->string('owner_name')->nullable()->after('customer_name');
            $table->string('operator_number', 60)->nullable()->after('owner_name');
            $table->string('issued_time', 5)->nullable()->after('issued_on');
            $table->string('vehicle_number', 40)->nullable()->after('issued_time');
        });

        Schema::create('tax_invoice_prints', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('number', 40);
            $table->foreignId('financial_document_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('party_id')->nullable();
            $table->string('customer_name');
            $table->string('owner_name')->nullable();
            $table->string('operator_number', 60)->nullable();
            $table->date('issued_on');
            $table->json('lines');
            $table->decimal('total', 18, 4)->default(0);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['organization_id', 'number']);
            $table->index(['organization_id', 'issued_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_invoice_prints');

        Schema::table('dispatch_certificates', function (Blueprint $table): void {
            $table->dropColumn(['owner_name', 'operator_number', 'issued_time', 'vehicle_number']);
        });
    }
};
