<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_print_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_document_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_template_id')->nullable()->constrained('document_templates')->nullOnDelete();
            $table->foreignId('printed_by')->nullable()->nullOnDelete();
            $table->string('print_type')->default('print'); // print, download, bulk_print
            $table->unsignedInteger('copy_number')->nullable();
            $table->longText('rendered_html')->nullable();
            $table->integer('page_count')->nullable();
            $table->string('paper_size', 20)->nullable();
            $table->boolean('duplex')->nullable();
            $table->timestamp('printed_at')->useCurrent();
            $table->timestamps();

            $table->index(['sales_document_id', 'printed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_print_logs');
    }
};
