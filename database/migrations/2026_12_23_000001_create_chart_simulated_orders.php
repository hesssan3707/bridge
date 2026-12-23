<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chart_simulated_accounts', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('balance', 24, 8)->default(1000);
            $table->timestamps();
        });
        Schema::create('chart_simulated_orders', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('account_id')->constrained('chart_simulated_accounts')->cascadeOnDelete();
            $table->foreignId('trend_line_id')->nullable()->constrained('strategy_trend_lines')->nullOnDelete();
            $table->string('symbol');
            $table->string('side', 4);
            $table->string('status', 12)->default('open');
            $table->decimal('risk_percent', 8, 4);
            $table->decimal('risk_amount', 24, 8);
            $table->decimal('last_price', 24, 10);
            $table->longText('state');
            $table->timestamps();
            $table->index(['account_id', 'side', 'status']);
            $table->unique('trend_line_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chart_simulated_orders');
        Schema::dropIfExists('chart_simulated_accounts');
    }
};
