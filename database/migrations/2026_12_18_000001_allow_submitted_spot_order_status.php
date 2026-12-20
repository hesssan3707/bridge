<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('spot_orders', function (Blueprint $table): void {
            $table->string('status')->default('New')->change();
        });
    }

    public function down(): void
    {
        DB::table('spot_orders')->where('status', 'Submitted')->update(['status' => 'New']);
    }
};
