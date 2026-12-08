<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_module_purchases', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->index();
            $table->unsignedBigInteger('app_module_id');
            $table->foreignId('app_module_plan_id')->nullable()->constrained('app_module_plans')->nullOnDelete();
            $table->unsignedBigInteger('payment_intent_id')->nullable();
            $table->string('gateway_definition_key');
            $table->string('gateway_reference')->nullable();
            $table->unsignedBigInteger('price');       // paisa snapshot
            $table->string('billing_cycle');
            $table->string('status');                  // pending | active | expired | cancelled | refunded
            $table->timestamp('purchased_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'app_module_id']);
            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_module_purchases');
    }
};
