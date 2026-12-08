<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_document_types', function (Blueprint $table) {
            $table->id();

            $table->string('name'); // e.g. Quotation, Sales Order, Invoice
            $table->string('code', 50);
            $table->unique('code');
            $table->string('alias', 50)->nullable(); // e.g. Quote, SO, INV
            $table->boolean('is_default')->default(false);
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->boolean('reserve_stock')->default(false);
            $table->foreignId('document_template_id')->nullable()->constrained('document_templates')->nullOnDelete();
            $table->text('description')->nullable();

            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_document_types');
    }
};
