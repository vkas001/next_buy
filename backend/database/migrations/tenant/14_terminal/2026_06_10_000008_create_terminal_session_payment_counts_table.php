<?php

use App\Models\Tenant\Terminal\TerminalSession;
use Ibiz\Modules\Masters\Models\PaymentMethod;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('terminal_session_payment_counts', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(TerminalSession::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(PaymentMethod::class)->constrained()->cascadeOnDelete();
            $table->bigInteger('counted_amount')->default(0);
            $table->timestamps();

            $table->unique(['terminal_session_id', 'payment_method_id'], 'uq_session_payment');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('terminal_session_payment_counts');
    }
};
