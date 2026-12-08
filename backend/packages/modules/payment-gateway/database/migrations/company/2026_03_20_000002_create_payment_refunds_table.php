<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_intent_id')->constrained('payment_intents')->cascadeOnDelete();
            $table->unsignedBigInteger('company_id')->nullable()->index();
            $table->string('gateway_definition_key');
            $table->string('gateway_reference')->nullable();
            $table->string('gateway_refund_id')->nullable();
            $table->unsignedBigInteger('amount');           // paisa
            $table->string('reason')->nullable();
            $table->string('status')->default('pending');   // pending | completed | failed
            $table->string('failure_reason')->nullable();
            $table->json('gateway_response')->nullable();
            $table->unsignedBigInteger('created_by_user_id')->nullable()->index();
            $table->timestamps();

            $table->index('payment_intent_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_refunds');
    }
};
