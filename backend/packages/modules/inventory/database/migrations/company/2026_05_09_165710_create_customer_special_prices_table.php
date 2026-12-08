<?php

use Ibiz\Modules\Accounting\Models\CompanyAccount;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('customer_special_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(CompanyAccount::class)->constrained();
            $table->foreignIdFor(Item::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(ItemUnit::class)->nullable()->constrained()->nullOnDelete();

            $table->bigInteger('special_price');
            $table->decimal('min_quantity', 15, 3)->default(1);
            $table->date('valid_from')->nullable();
            $table->date('valid_to')->nullable();
            $table->text('reason')->nullable();
            $table->boolean('is_active')->default(true);

            $table->timestamps();
            $table->unique(['company_account_id', 'item_id', 'item_unit_id', 'min_quantity'], 'unique_customer_special');

            $table->index(['company_account_id', 'item_id', 'valid_from', 'valid_to'], 'customer_special_prices_account_item_dates_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customer_special_prices');
    }
};
