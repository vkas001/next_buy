<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cbms_logs', function (Blueprint $table) {
            $table->id();
            $table->string('document_type');             // polymorphic: SalesDocument, etc.
            $table->unsignedBigInteger('document_id');
            $table->string('action');                    // bill, credit_note
            $table->string('status', 20);                // pending, synced, failed
            $table->json('request_payload')->nullable();
            $table->string('response_code', 10)->nullable();
            $table->text('response_body')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->index(['document_type', 'document_id'], 'cbms_logs_document_idx');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cbms_logs');
    }
};
