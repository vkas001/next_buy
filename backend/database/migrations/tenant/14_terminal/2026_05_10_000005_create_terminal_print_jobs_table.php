<?php

use App\Models\Tenant\Terminal\Terminal;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('terminal_print_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(Terminal::class)->constrained()->cascadeOnDelete();
            $table->string('job_type');
            $table->string('idempotency_key', 100)->nullable()->unique();
            $table->text('content');
            $table->string('status')->default('queued');
            $table->integer('priority')->default(0);
            $table->integer('pages')->nullable();
            $table->integer('attempts')->default(0);
            $table->text('error_message')->nullable();
            $table->dateTime('queued_at');
            $table->dateTime('printed_at')->nullable();
            $table->dateTime('failed_at')->nullable();
            $table->foreignIdFor(User::class, 'created_by')->nullable()->cascadeOnDelete();
            $table->timestamps();

            $table->index(['terminal_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('terminal_print_jobs');
    }
};
