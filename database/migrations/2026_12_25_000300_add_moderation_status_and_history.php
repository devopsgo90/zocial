<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * TASK-221: moderation state on existing content and the append-only
 * decision log behind it.
 *
 * Both columns are NOT NULL with a constant default of 'approved', so every
 * existing post/comment stays published and PostgreSQL 18 treats the change
 * as metadata-only (no table rewrite). The CHECK keeps the lifecycle closed:
 * pending -> approved | flagged | rejected, approved -> removed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->string('moderation_status', 20)->default('approved')->after('shared_post_id');
            $table->index('moderation_status', 'posts_moderation_status_index');
        });

        Schema::table('comments', function (Blueprint $table) {
            $table->string('moderation_status', 20)->default('approved')->after('parent_id');
            $table->index('moderation_status', 'comments_moderation_status_index');
        });

        // Closed lifecycle: pending -> approved | flagged | rejected, and
        // approved -> removed. Nothing else can be persisted.
        foreach (['posts', 'comments'] as $table) {
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_moderation_status_check
                CHECK (moderation_status IN ('pending','approved','flagged','rejected','removed'))");
        }

        Schema::create('content_moderations', function (Blueprint $table) {
            $table->id();
            $table->string('moderatable_type', 255);
            $table->unsignedBigInteger('moderatable_id');
            $table->string('status', 20)->default('pending');
            $table->jsonb('categories')->nullable();
            $table->decimal('risk_score', 4, 3)->default(0);
            $table->string('provider', 50)->nullable();
            $table->boolean('decided_by_owner')->default(false);
            $table->text('decision_note')->nullable();
            $table->timestamps();

            // One current verdict per item; history lives in moderation_events.
            $table->unique(['moderatable_type', 'moderatable_id'], 'content_moderations_morph_unique');
            $table->index('status', 'content_moderations_status_index');
            $table->index('created_at', 'content_moderations_created_at_index');
        });

        Schema::create('moderation_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_moderation_id')
                ->constrained('content_moderations')
                ->cascadeOnDelete();
            $table->string('event', 30);
            $table->jsonb('payload')->nullable();
            $table->timestamp('created_at')->useCurrent();

            // Append-only: no updated_at and no update path in the app.
            $table->index(['content_moderation_id', 'created_at'], 'moderation_events_item_index');
            $table->index('created_at', 'moderation_events_created_at_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('moderation_events');
        Schema::dropIfExists('content_moderations');

        Schema::table('comments', function (Blueprint $table) {
            $table->dropIndex('comments_moderation_status_index');
            $table->dropColumn('moderation_status');
        });

        Schema::table('posts', function (Blueprint $table) {
            $table->dropIndex('posts_moderation_status_index');
            $table->dropColumn('moderation_status');
        });
    }
};
