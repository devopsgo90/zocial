<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TASK-157: responsive variants map for photos — {"1200": "path", "600": …,
 * "150": …} — produced by GenerateMediaVariants. The 150 variant doubles as
 * the blur placeholder.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('post_media', function (Blueprint $table) {
            $table->jsonb('variants')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('post_media', function (Blueprint $table) {
            $table->dropColumn('variants');
        });
    }
};
