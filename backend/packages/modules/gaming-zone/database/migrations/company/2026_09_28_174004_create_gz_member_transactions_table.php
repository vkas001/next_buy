<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Member prepaid-balance movements (top-ups and session debits). Each row is the
 * auditable source for a prepaid-liability voucher (top-ups) and the projection
 * behind `gz_members.balance_minor`, so a member's balance is always the sum of
 * its transactions rather than a directly-mutated number.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('gz_member_transactions')) {
            return;
        }

        Schema::create('gz_member_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('member_id')->constrained('gz_members')->cascadeOnDelete();
            $table->string('type', 20);
            $table->bigInteger('amount_minor');
            $table->bigInteger('balance_after_minor');
            $table->foreignId('session_id')->nullable()->constrained('gz_sessions')->nullOnDelete();
            $table->string('reference', 120)->nullable();
            $table->timestamps();

            $table->index(['member_id', 'type'], 'gz_member_transactions_member_type_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gz_member_transactions');
    }
};
