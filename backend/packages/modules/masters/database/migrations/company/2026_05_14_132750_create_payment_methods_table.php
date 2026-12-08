<?php

use Ibiz\Modules\Accounting\Models\CompanyAccount;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();

            $table->string('name');
            $table->string('code', 50);
            $table->string('category', 50);
            $table->foreignIdFor(CompanyAccount::class)->nullable()->constrained()->nullOnDelete();

            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);

            $table->timestamps();
            $table->softDeletes();

            $table->unique('code');
            $table->index('category');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_methods');
    }
};
