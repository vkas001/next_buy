<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_module_plans', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('app_module_id');
            $table->string('name');                // Monthly | Yearly | Lifetime
            $table->string('billing_cycle');       // one_time | monthly | yearly
            $table->unsignedBigInteger('price');   // paisa
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['app_module_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_module_plans');
    }
};
