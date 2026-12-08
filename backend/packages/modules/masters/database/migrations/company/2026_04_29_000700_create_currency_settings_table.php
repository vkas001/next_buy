<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('currency_settings')) {
            return;
        }

        Schema::create('currency_settings', function (Blueprint $table) {
            $table->id();
            $table->string('currency_name')->default('NPR');
            $table->string('symbol')->nullable();
            $table->string('string')->nullable();
            $table->string('sub_string')->nullable();
            $table->string('format')->nullable();
            $table->string('character')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('currency_settings');
    }
};
