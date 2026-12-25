<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // TASK-236: daily impression/click counters (plan B.2/B.6). One row per
        // ad per day; the unique pair makes the TASK-241 upsert idempotent.
        Schema::create('ad_daily_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('advertisement_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->unsignedBigInteger('impressions')->default(0);
            $table->unsignedBigInteger('clicks')->default(0);

            $table->unique(['advertisement_id', 'date'], 'ad_daily_stats_advertisement_id_date_unique');
            $table->index('date', 'ad_daily_stats_date_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_daily_stats');
    }
};