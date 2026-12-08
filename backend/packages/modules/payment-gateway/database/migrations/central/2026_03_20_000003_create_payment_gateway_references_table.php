<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_gateway_references', function (Blueprint $table) {
            $table->id();
            $table->string('gateway_definition_key');
            $table->string('gateway_reference')->index();
            $table->string('scope');                       // company | tenant
            $table->string('tenant_id')->nullable()->index();
            $table->unsignedBigInteger('company_id')->nullable()->index();
            $table->unsignedBigInteger('intent_id');
            $table->string('intent_connection');           // tenant | company
            $table->timestamps();

            $table->unique(['gateway_definition_key', 'gateway_reference'], 'gw_ref_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_gateway_references');
    }
};
