<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Document number counters, scoped to a numbering type + branch + terminal +
 * fiscal year + series.
 *
 * `scope_key` is a deterministic digest of the scope tuple. It exists because
 * MySQL unique indexes treat NULLs as distinct — relying on the nullable scope
 * columns alone would let duplicate wildcard rows slip in. The service always
 * writes `scope_key`, so `(numbering_type_id, scope_key)` is a hard uniqueness
 * guarantee. NULL scope columns mean "any" (wildcard) and are resolved by the
 * allocator, most-specific first.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('document_number_sequences');

        Schema::create('document_number_sequences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('numbering_type_id')->constrained('numbering_types')->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id')->nullable()->comment('NULL = any branch');
            $table->unsignedBigInteger('terminal_id')->nullable()->comment('NULL = branch-wide (back-office/central)');
            $table->unsignedBigInteger('fiscal_year_id')->nullable()->comment('NULL = any fiscal year (non-tax types only)');
            $table->string('series')->nullable()->comment('Discriminator such as tax_invoice / credit_note');
            $table->string('scope_key', 191)->comment('Digest of (type, branch, terminal, fiscal_year, series)');
            $table->string('prefix')->nullable();
            $table->string('suffix')->nullable();
            $table->string('sequence_format', 255);
            $table->unsignedBigInteger('next_number')->default(1)->comment('The number about to be issued');
            $table->unsignedTinyInteger('padding')->default(4);
            $table->string('reset_period')->nullable();
            $table->string('last_generated_no')->nullable();
            $table->boolean('is_locked')->default(false)->comment('Closed fiscal year — allocation refused');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['numbering_type_id', 'scope_key'], 'dns_type_scope_uq');
            $table->index(['numbering_type_id', 'fiscal_year_id'], 'dns_type_fy_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_number_sequences');
    }
};
