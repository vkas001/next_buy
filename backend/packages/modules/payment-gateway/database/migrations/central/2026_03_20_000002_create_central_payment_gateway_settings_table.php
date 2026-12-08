<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('central_payment_gateway_settings', function (Blueprint $table) {
            $table->id();
            $table->string('gateway_definition_key')->unique();
            $table->text('encrypted_credentials'); // Laravel Crypt::encrypt of credentials array
            $table->boolean('is_active')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('central_payment_gateway_settings');
    }
};
