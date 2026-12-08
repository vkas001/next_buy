<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Party-type catalog (central). A party type is the category-specific role a
 * party plays — student, patient, customer, client, guest, member, supplier —
 * keyed by company category, mirroring `module_categories`. The special
 * category key `*` holds the universal types every category gets
 * (customer/supplier).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('party_types')) {
            return;
        }

        Schema::create('party_types', function (Blueprint $table) {
            $table->id();
            $table->string('category_key', 100);   // company_categories.key, or '*' (universal)
            $table->string('key', 100);             // student | patient | customer | ...
            $table->string('label');                // Student
            $table->string('plural');               // Students
            $table->boolean('is_system')->default(true);
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['category_key', 'key'], 'party_types_category_key_unique');
            $table->index(['category_key', 'is_active', 'sort_order'], 'party_types_category_active_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('party_types');
    }
};
