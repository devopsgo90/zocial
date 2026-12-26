<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * S2 (TASK-276): user/group events. Mirrors the posts table conventions
     * (visibility enum, moderation_status default approved + soft deletes)
     * so the shared ModeratedContent scope and policies work unchanged.
     */
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table): void {
            $table->id();
            // Named user_id (not creator_id) so the shared ModeratedContent
            // author-exception scope works on events unchanged.
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('group_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('slug')->unique();
            $table->string('title', 140);
            $table->text('description')->nullable();
            $table->string('location', 255)->nullable();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at')->nullable();
            $table->string('visibility', 20)->default('public');
            $table->string('moderation_status', 20)->default('pending');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['starts_at', 'moderation_status']);
            $table->index(['group_id', 'starts_at']);
        });

        Schema::create('event_attendees', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('response', 20); // going | interested
            $table->timestamps();

            $table->unique(['event_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_attendees');
        Schema::dropIfExists('events');
    }
};
