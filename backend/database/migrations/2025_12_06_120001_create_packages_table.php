<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreatePackagesTable extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('packages', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique(); // basic, standard, premium, enterprise
            $table->string('display_name');
            $table->text('description')->nullable();
            $table->bigInteger('price')->default(0);
            $table->enum('billing_cycle', ['monthly', 'yearly', 'lifetime'])->default('monthly');

            // Feature limits
            $table->integer('max_users')->default(5);
            $table->integer('max_companies')->default(1);
            $table->integer('max_storage_mb')->default(1000);
            $table->integer('max_invoices_per_month')->default(100);
            $table->integer('max_clients')->default(50);

            // Feature toggles
            $table->json('features')->nullable(); // JSON array of enabled features

            // Package settings
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('packages');
    }
}
