<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Carriers a shipment is handed to (fleet operator or third-party hauler).
 * Company-tier: isolated by company database, no company_id column.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('log_carriers')) {
            return;
        }

        Schema::create('log_carriers', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code', 60)->unique();
            $table->string('contact', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('log_carriers');
    }
};
