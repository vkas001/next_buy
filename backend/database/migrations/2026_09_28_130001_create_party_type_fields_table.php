<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Field config per party type (central). Drives both the dynamic UI form and
 * server-side validation of the party `attributes` JSON blob. Presentation
 * (label/type/options) + light validation only — never business logic.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('party_type_fields')) {
            return;
        }

        Schema::create('party_type_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('party_type_id')->constrained('party_types')->cascadeOnDelete();
            $table->string('key', 100);
            $table->string('label');
            // text|textarea|number|money|select|boolean|date|email|phone
            $table->string('type', 30)->default('text');
            $table->boolean('is_required')->default(false);
            $table->json('options')->nullable();     // for select: [{value,label}]
            $table->json('default')->nullable();
            $table->json('validation')->nullable();  // {min,max,maxLength,minLength,pattern}
            $table->string('placeholder')->nullable();
            $table->string('help')->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['party_type_id', 'key'], 'party_type_fields_type_key_unique');
            $table->index(['party_type_id', 'is_active', 'sort_order'], 'party_type_fields_type_active_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('party_type_fields');
    }
};
