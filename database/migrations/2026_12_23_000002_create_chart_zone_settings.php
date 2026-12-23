<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chart_zone_settings', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trend_line_id')->unique()->constrained('strategy_trend_lines')->cascadeOnDelete();
            $table->string('direction', 4);
            $table->decimal('risk_percent', 8, 4);
            $table->longText('entries');
            $table->timestamps();
            $table->index(['user_id', 'direction']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chart_zone_settings');
    }
};
