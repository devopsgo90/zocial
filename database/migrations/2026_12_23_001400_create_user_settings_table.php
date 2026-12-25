<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->enum('privacy_default', ['public', 'friends', 'private'])->default('friends');
            $table->enum('profile_visibility', ['public', 'friends', 'private'])->default('public');
            $table->boolean('show_friend_list')->default(true);
            $table->boolean('notify_friend_requests')->default(true);
            $table->boolean('notify_likes')->default(true);
            $table->boolean('notify_comments')->default(true);
            $table->boolean('notify_shares')->default(true);
            $table->boolean('notify_messages')->default(true);
            $table->json('notification_prefs')->nullable();
            $table->string('theme', 20)->default('system');
            $table->string('language', 5)->default('en');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_settings');
    }
};
