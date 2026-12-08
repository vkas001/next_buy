<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cbms_configs', function (Blueprint $table) {
            $table->id();
            $table->string('username');
            $table->string('password');
            $table->string('seller_pan', 20);
            $table->string('environment', 10)->default('test'); // test, live
            $table->boolean('is_active')->default(false);
            $table->timestamps();

            $table->unique('seller_pan');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cbms_configs');
    }
};
