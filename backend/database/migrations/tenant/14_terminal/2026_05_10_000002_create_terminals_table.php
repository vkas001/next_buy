<?php

use App\Models\Tenant\Terminal\TerminalType;
use Ibiz\Modules\Accounting\Models\CompanyAccount;
use Ibiz\Modules\Masters\Models\DocumentTemplate;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('terminals', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable()->index();
            $table->unsignedBigInteger('branch_id')->nullable()->index();
            $table->foreignIdFor(TerminalType::class)->constrained()->cascadeOnDelete();
            $table->string('terminal_code');
            $table->string('name');
            $table->string('serial_number')->nullable();
            $table->string('mac_address')->nullable();
            $table->string('ip_address')->nullable();
            $table->string('status')->default('active');
            $table->timestamp('last_heartbeat_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignIdFor(CompanyAccount::class, 'default_company_account_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignIdFor(DocumentTemplate::class)->nullable()->constrained('document_templates')->nullOnDelete();
            $table->timestamps();

            $table->unique('terminal_code');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('terminals');
    }
};
