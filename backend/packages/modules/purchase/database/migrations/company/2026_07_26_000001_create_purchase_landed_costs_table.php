<?php

use Ibiz\Modules\Purchase\Models\GoodReceiptNote;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Landed costs (freight/duty/insurance) attached to a GRN. Their amount is
     * allocated across the GRN's accepted lines and folded into the item unit
     * cost by the stock movement at GRN confirm (design §15 — inventory §15.4).
     */
    public function up(): void
    {
        Schema::create('purchase_landed_costs', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(GoodReceiptNote::class)->constrained()->cascadeOnDelete();

            $table->string('name', 120);
            $table->string('code', 50)->nullable();
            $table->bigInteger('amount')->default(0);

            // How the amount spreads across the GRN lines.
            $table->enum('allocation_basis', ['value', 'quantity'])->default('value');

            // Bridge ids: debit account (capitalised into stock / direct expense)
            // and optional credit account (defaults to the GRN supplier).
            $table->unsignedBigInteger('company_account_id')->nullable();
            $table->unsignedBigInteger('supplier_account_id')->nullable();

            $table->enum('status', ['draft', 'posted', 'cancelled'])->default('draft');
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('created_by_user_id')->nullable();
            $table->text('notes')->nullable();

            $table->timestamps();

            $table->index(['good_receipt_note_id', 'status'], 'idx_landed_cost_grn_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('purchase_landed_costs');
    }
};
