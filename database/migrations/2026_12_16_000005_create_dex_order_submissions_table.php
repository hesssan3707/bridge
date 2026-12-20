<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dex_order_submissions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_exchange_id');
            $table->string('provider', 16);
            $table->string('account_fingerprint', 64);
            $table->string('client_order_id', 36);
            $table->string('parameter_hash', 64);
            $table->json('parameters');
            $table->string('state', 24);
            $table->string('transaction_hash')->nullable();
            $table->string('exchange_order_id')->nullable();
            $table->string('exchange_status')->nullable();
            $table->timestamps();
            $table->unique(['provider', 'account_fingerprint', 'client_order_id'], 'dex_submission_identity_unique');
            $table->index(['user_exchange_id', 'state']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dex_order_submissions');
    }
};
