<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A test line on a lab order, carrying its own result. Money is integer minor
 * units; `quantity` is decimal(19,3); `amount_minor` is server-computed.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hosp_lab_order_lines')) {
            return;
        }

        Schema::create('hosp_lab_order_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('hosp_lab_orders')->cascadeOnDelete();
            $table->foreignId('lab_test_id')->constrained('hosp_lab_tests')->cascadeOnDelete();
            $table->decimal('quantity', 19, 3)->default(1);
            $table->bigInteger('price_minor')->default(0);
            $table->bigInteger('amount_minor')->default(0);
            $table->decimal('result_value', 19, 3)->nullable();
            $table->string('result_text')->nullable();
            $table->string('result_flag', 20)->nullable(); // normal|low|high|critical
            $table->dateTime('resulted_at')->nullable();
            $table->unsignedBigInteger('resulted_by')->nullable();
            $table->timestamps();

            $table->index(['order_id'], 'hosp_lab_order_lines_order_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hosp_lab_order_lines');
    }
};
