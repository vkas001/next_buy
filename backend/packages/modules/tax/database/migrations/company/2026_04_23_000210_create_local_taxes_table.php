<?php

use Ibiz\Modules\Setup\Models\Branch;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('local_taxes', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(Branch::class)->constrained()->cascadeOnDelete();
            $table->string('local_city')->index();
            $table->enum('default_type', ['goods', 'services'])->default('goods');
            $table->decimal('rate_import_export', 10, 2)->default(0);
            $table->decimal('rate_import_export_schg', 10, 2)->default(0);
            $table->decimal('entry_tax', 10, 2)->default(0);
            $table->decimal('service_tax', 10, 2)->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();

            $table->unique(['branch_id', 'local_city']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('local_taxes');
    }
};
