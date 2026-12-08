<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A transport route with its flat fee. `fee_minor` is signed integer minor
 * units (per the money policy).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('school_transport_routes')) {
            return;
        }

        Schema::create('school_transport_routes', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code', 60)->unique();
            $table->bigInteger('fee_minor')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_transport_routes');
    }
};
