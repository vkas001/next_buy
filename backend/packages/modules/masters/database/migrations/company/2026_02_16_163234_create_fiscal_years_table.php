<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('fiscal_years', function (Blueprint $table) {
            $table->id();

            // Core data
            $table->unsignedInteger('rank');
            $table->string('name');
            $table->string('code', 50);
            $table->date('start_date');
            $table->date('end_date');

            // Status flags
            $table->boolean('is_current')->default(false);
            $table->boolean('allow_entry')->default(false);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_closed')->default(false);
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->unique('rank');
            $table->unique('name');
            $table->unique('code');
            $table->unique('start_date');
            $table->unique('end_date');
            $table->unique('is_current')
                ->where('is_current', true);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('fiscal_years');
    }
};
