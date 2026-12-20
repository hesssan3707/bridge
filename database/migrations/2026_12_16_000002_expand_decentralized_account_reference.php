<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('decentralized_accounts', function (Blueprint $table) {
            $table->string('account_reference', 64)->change();
        });
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('decentralized_accounts')->whereRaw('LENGTH(account_reference) > 32')->exists()) {
            throw new \RuntimeException('Cannot shorten account references while longer references exist.');
        }

        Schema::table('decentralized_accounts', function (Blueprint $table) {
            $table->string('account_reference', 32)->change();
        });
    }
};
