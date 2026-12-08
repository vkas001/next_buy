<?php

declare(strict_types=1);

use App\Models\Package;
use App\Models\PackageFeature;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreatePackageFeaturesTable extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('package_features', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique(); // e.g., 'invoicing', 'inventory', 'payroll'
            $table->string('name'); // Display name
            $table->string('category')->default('general'); // accounting, reporting, integrations, etc.
            $table->text('description')->nullable();
            $table->boolean('is_core')->default(false); // Core features available in all packages
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Pivot table for packages and features
        Schema::create('package_feature_pivot', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(Package::class)->constrained()->onDelete('cascade');
            $table->foreignIdFor(PackageFeature::class)->constrained()->onDelete('cascade');
            $table->json('limits')->nullable(); // Feature-specific limits
            $table->timestamps();

            $table->unique(['package_id', 'package_feature_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('package_feature_pivot');
        Schema::dropIfExists('package_features');
    }
}
