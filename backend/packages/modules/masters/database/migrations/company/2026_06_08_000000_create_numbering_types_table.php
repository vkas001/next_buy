<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Numbering type catalog.
 *
 * A "numbering type" is a document family that needs its own sequence
 * (sales invoice, purchase bill, voucher, payslip, ...). Rows are produced from
 * each module's `payloads/numbering.yaml` by NumberingTypeSeeder, so adding a
 * module never requires a change to the kernel or this migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('numbering_types')) {
            return;
        }

        Schema::create('numbering_types', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique()->comment('Stable, module-prefixed key, e.g. sales.invoice');
            $table->string('label');
            $table->string('module_key')->nullable();
            $table->string('model')->nullable()->comment('Backing model FQCN — metadata only, never used for lookup');
            $table->json('scopes')->nullable()->comment('Declared dimensions: branch, terminal, fiscal_year');
            $table->json('series')->nullable()->comment('Allowed series discriminators for this type');
            $table->boolean('required')->default(false)->comment('true = missing sequence is a hard error');
            $table->string('default_format', 255);
            $table->unsignedTinyInteger('default_padding')->default(4);
            $table->string('reset_period')->default('fiscal_year');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('numbering_types');
    }
};
