<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('chart_trading_session_history');
        Schema::dropIfExists('chart_trading_preferences');
    }

    public function down(): void
    {
    }
};
