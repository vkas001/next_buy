<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discount_structures', function (Blueprint $table) {
            $table->id();
            $table->string('name')->index();
            $table->enum('type', ['fixed', 'percentage'])->default('percentage');
            $table->enum('discount_on', ['item', 'bill', 'net'])->default('bill');
            $table->string('caption')->nullable();
            $table->string('discount_as')->nullable();
            $table->string('application_type')->nullable();
            $table->decimal('value', 15, 2)->default(0);
            $table->string('alias')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->text('description')->nullable();
            $table->timestamps();

            $table->unique('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discount_structures');
    }
};
