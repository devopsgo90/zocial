<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('groups', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 140)->unique();
            $table->text('description')->nullable();
            $table->string('avatar_path', 500)->nullable();
            $table->string('cover_photo_path', 500)->nullable();
            $table->enum('privacy', ['public', 'private'])->default('public');
            $table->foreignId('creator_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('members_count')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['privacy', 'members_count']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('groups');
    }
};
