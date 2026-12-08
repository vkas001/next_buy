<?php

use Ibiz\Modules\Accounting\Models\AccountGroup;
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
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();

            $table->string('name')->index();
            $table->string('code')->nullable()->index();
            $table->string('alias')->nullable()->index();
            $table->foreignIdFor(AccountGroup::class)
                ->nullable()
                ->constrained()
                ->nullOnDelete();

            $table->string('address_line_1')->nullable();
            $table->string('address_line_2')->nullable();
            $table->string('tax_number')->nullable()->index();
            $table->string('phone_number')->nullable()->index();
            $table->string('email')->nullable()->index();
            $table->string('website')->nullable()->index();
            $table->string('fax')->nullable()->index();
            $table->string('contact_person_name')->nullable()->index();
            $table->string('contact_person_number')->nullable()->index();
            $table->string('tin_number')->nullable()->index();

            $table->string('print_name')->nullable();
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true)->index();
            $table->enum('default_balance_type', ['D', 'C'])->default('D');
            $table->text('notes')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('accounts');
    }
};

