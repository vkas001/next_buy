<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateTenantsTable extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('name')->index();

            $table->unsignedBigInteger('package_id')->nullable()->index();
            $table->timestamp('package_expires_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->integer('max_users')->nullable();
            $table->integer('max_companies')->nullable();
            $table->integer('max_storage_mb')->nullable();

            $table->timestamps();
            $table->json('data')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
}
