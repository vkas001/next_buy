<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integration_biometrics', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('employee_id');
            $table->string('modality', 16);
            $table->unsignedSmallInteger('finger_index')->nullable();
            $table->string('template_format');
            $table->text('template_encrypted');
            $table->unsignedSmallInteger('quality')->nullable();
            $table->string('definition_key');
            $table->string('status', 16)->default('active');
            $table->timestamp('consented_at')->nullable();
            $table->timestamp('enrolled_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'modality']);
            $table->unique(
                ['employee_id', 'modality', 'finger_index', 'definition_key'],
                'integration_biometrics_subject_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_biometrics');
    }
};
