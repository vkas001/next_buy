<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {

        Schema::create('company_currency_settings', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('base_currency_id')->constrained('currencies')->restrictOnDelete();
            // Nullable = "same as base" (UpsertCurrencySettingRequest marks it nullable).
            $table->foreignId('display_currency_id')->nullable()->constrained('currencies')->nullOnDelete();
            $table->boolean('allow_multi_currency')->default(false);

            $table->enum('currency_format_type', ['south_asian', 'international'])->default('south_asian');

            $table->string('thousand_separator', 1)->default(',');
            $table->string('decimal_separator', 1)->default('.');
            $table->unsignedTinyInteger('decimal_places')->default(2);

            // Operational money precision (R58/R59). `calculation_factor` is the
            // explicit scaled-unit factor for this company/currency pair — it is
            // user-configurable (100, 1000, 10000, …), NEVER inferred from the
            // currency code, and defaults to 100 so existing factor-100 data keeps
            // its exact meaning. `calculation_scale` is the arithmetic precision,
            // `posting_scale` the authoritative settled precision, and
            // `display_scale` the render precision. Posted documents snapshot all
            // four so later setting changes never reinterpret history.
            $table->unsignedInteger('calculation_factor')->default(100);
            $table->unsignedTinyInteger('calculation_scale')->default(2);
            $table->unsignedTinyInteger('display_scale')->default(2);
            $table->unsignedTinyInteger('posting_scale')->default(2);

            // Display preferences (per-currency defaults)
            $table->boolean('show_symbol')->default(true);
            $table->enum('symbol_position', ['before', 'after'])->default('before');
            $table->boolean('show_symbol_space')->default(true);
            $table->boolean('show_code')->default(false);

            // Rounding (per-currency defaults)
            $table->string('rounding_method')->default('half_up');
            $table->unsignedTinyInteger('rounding_precision')->default(2);
            $table->string('amount_in_words_language')->default('en');

            $table->boolean('is_active')->default(true);

            $table->timestamps();

            $table->index(['is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_currency_settings');
    }
};
