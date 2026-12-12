<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('economic_news', function (Blueprint $table) {
            $table->id();
            $table->string('event_key', 64)->unique();
            $table->string('country', 8)->index();
            $table->string('event', 255);
            $table->string('impact', 40)->nullable();
            $table->string('unit', 40)->nullable();
            $table->string('estimate', 80)->nullable();
            $table->string('previous', 80)->nullable();
            $table->string('actual', 80)->nullable();
            $table->timestamp('event_at')->index();
            $table->timestamps();
        });

        Schema::create('economic_news_syncs', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 40)->unique();
            $table->timestamp('checked_at')->nullable();
            $table->timestamp('next_fetch_at')->nullable();
            $table->boolean('has_events')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('economic_news_syncs');
        Schema::dropIfExists('economic_news');
    }
};
