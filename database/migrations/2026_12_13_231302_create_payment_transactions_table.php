<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Every incoming bank transfer reported by SePay, kept for reconciliation; provider_txn_id makes retries harmless.
        Schema::create('payment_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 20);
            $table->string('provider_txn_id', 64);
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('gateway', 50)->nullable();
            $table->string('account_number', 30)->nullable();
            $table->string('transfer_type', 5);
            $table->unsignedBigInteger('amount');
            $table->string('content', 500)->nullable();
            $table->string('reference_code', 100)->nullable();
            $table->timestamp('transacted_at')->nullable();
            $table->string('result', 20);
            $table->json('payload');
            $table->timestamps();

            $table->unique(['provider', 'provider_txn_id']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->string('paid_via', 10)->nullable()->after('paid_at');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('paid_via');
        });

        Schema::dropIfExists('payment_transactions');
    }
};
