<?php

use App\Models\User;
use Ibiz\Modules\Inventory\Models\Item\Item;
use Ibiz\Modules\Inventory\Models\Item\ItemUnit;
use Ibiz\Modules\Inventory\Models\Item\PriceTier;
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
        Schema::create('price_change_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(Item::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(ItemUnit::class)->nullable()->constrained()->nullOnDelete();
            $table->foreignIdFor(PriceTier::class)->constrained()->cascadeOnDelete();

            $table->enum('price_type', ['purchase', 'sale', 'mrp', 'min_sale']);
            $table->bigInteger('old_price');
            $table->bigInteger('new_price');
            $table->decimal('percentage_change', 8, 2)->virtualAs('CASE WHEN old_price > 0 THEN ((new_price - old_price) / old_price * 100) ELSE 0 END');

            $table->text('reason')->nullable();
            $table->foreignIdFor(User::class, 'changed_by_user_id');

            $table->timestamp('changed_at')->useCurrent();

            $table->index(['item_id', 'changed_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('price_change_histories');
    }
};
