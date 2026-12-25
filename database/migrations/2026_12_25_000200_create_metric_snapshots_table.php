<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // TASK-211: metric history. PK (resolution, bucket_at) makes every
        // write idempotent: a sampler rerun for the same bucket upserts
        // instead of duplicating. online_users is nullable because presence
        // was never measured before the owner console existed.
        Schema::create('metric_snapshots', function (Blueprint $table) {
            $table->string('resolution', 2);
            $table->timestamp('bucket_at');
            $table->unsignedInteger('online_users')->nullable();
            $table->unsignedInteger('online_peak')->nullable();
            $table->unsignedBigInteger('registrations')->default(0);
            $table->unsignedBigInteger('posts')->default(0);
            $table->unsignedBigInteger('likes')->default(0);
            $table->unsignedBigInteger('comments')->default(0);
            $table->unsignedBigInteger('shares')->default(0);

            $table->primary(['resolution', 'bucket_at']);
            $table->index('bucket_at', 'metric_snapshots_bucket_at_index');
        });

        // TASK-211: additive range indexes. None of these tables had an
        // index leading with created_at, which is how the sampler, rollup and
        // time-series queries filter and order activity.
        Schema::table('users', fn (Blueprint $table) => $table->index('created_at', 'users_created_at_index'));
        Schema::table('posts', fn (Blueprint $table) => $table->index('created_at', 'posts_created_at_index'));
        Schema::table('comments', fn (Blueprint $table) => $table->index('created_at', 'comments_created_at_index'));
        Schema::table('likes', fn (Blueprint $table) => $table->index('created_at', 'likes_created_at_index'));
    }

    public function down(): void
    {
        Schema::table('likes', fn (Blueprint $table) => $table->dropIndex('likes_created_at_index'));
        Schema::table('comments', fn (Blueprint $table) => $table->dropIndex('comments_created_at_index'));
        Schema::table('posts', fn (Blueprint $table) => $table->dropIndex('posts_created_at_index'));
        Schema::table('users', fn (Blueprint $table) => $table->dropIndex('users_created_at_index'));

        Schema::dropIfExists('metric_snapshots');
    }
};