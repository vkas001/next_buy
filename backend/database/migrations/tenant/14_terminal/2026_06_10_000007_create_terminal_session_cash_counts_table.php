<?php

use App\Models\Tenant\Terminal\TerminalSession;
use Ibiz\Modules\Masters\Models\CashDenomination;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('terminal_session_cash_counts', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(TerminalSession::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(CashDenomination::class)->constrained()->cascadeOnDelete();
            $table->unsignedInteger('quantity')->default(0);
            $table->timestamps();

            $table->unique(['terminal_session_id', 'cash_denomination_id'], 'uq_session_denomination');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('terminal_session_cash_counts');
    }
};
