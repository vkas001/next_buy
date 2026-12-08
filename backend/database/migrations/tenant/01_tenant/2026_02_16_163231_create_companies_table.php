 <?php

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
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique()->index();
            $table->string('alias')->unique()->nullable()->index();
            $table->string('print_name')->nullable()->index();
            $table->string('short_name')->nullable();
            $table->enum('date_type', ['AD', 'BS'])->default('BS');
            $table->string('country')->nullable();
            $table->string('state')->nullable();
            $table->string('city')->nullable();
            $table->string('address_line_1')->nullable();
            $table->string('address_line_2')->nullable();
            $table->string('pincode')->nullable();
            $table->string('phone_number')->nullable();
            $table->string('email')->nullable();
            $table->string('fax')->nullable();
            $table->string('website')->nullable();
            $table->string('tax_number')->nullable();
            $table->string('tin')->nullable();
            $table->string('category')->nullable()->index()->comment('Industry category key → company_categories.key (e.g. hospital, school, factory)');
            $table->boolean('is_active')->default(true);
            $table->json('tracking')->nullable()->comment('Extensible tracking data: {setup_checklist: {key: {status, section, ...}}, ...}');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('companies');
    }
};
