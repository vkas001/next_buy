<?php

use App\Models\Tenant\Terminal\TerminalSession;
use Ibiz\Modules\Sales\Models\SalesDocument;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('terminal_session_sales', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(TerminalSession::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(SalesDocument::class)->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('company_id')->nullable()->index();
            $table->unsignedBigInteger('branch_id')->nullable()->index();
            $table->string('document_number', 50)->nullable();
            $table->string('payment_type', 20)->nullable();
            $table->bigInteger('total_amount')->default(0);
            $table->bigInteger('cash_amount')->default(0);
            $table->bigInteger('card_amount')->default(0);
            $table->timestamps();

            $table->unique(['terminal_session_id', 'sales_document_id'], 'uq_session_sale');
            $table->unique('sales_document_id', 'uq_session_sale_document');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('terminal_session_sales');
    }
};
