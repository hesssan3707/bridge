<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('futures_order_dispatches', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_exchange_id');
            $table->boolean('is_demo');
            $table->string('symbol', 30);
            $table->string('client_order_id', 64);
            $table->unsignedBigInteger('local_order_id')->nullable();
            $table->string('exchange_order_id')->nullable();
            $table->json('order_parameters');
            $table->json('local_attributes');
            $table->string('state', 20);
            $table->timestamps();
            $table->unique(['user_exchange_id', 'is_demo', 'client_order_id'], 'futures_dispatch_client_unique');
            $table->index(['user_exchange_id', 'is_demo', 'symbol', 'state'], 'futures_dispatch_unresolved_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('futures_order_dispatches');
    }
};
