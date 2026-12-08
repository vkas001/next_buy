<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A hostel (boarding house). `type` is a free-text classification
 * (e.g. boys · girls · mixed).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('school_hostels')) {
            return;
        }

        Schema::create('school_hostels', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code', 60)->unique();
            $table->string('type', 40)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_hostels');
    }
};
