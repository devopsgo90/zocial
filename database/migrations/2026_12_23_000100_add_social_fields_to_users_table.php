<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 30)->unique()->after('name');
            $table->string('avatar_path', 500)->nullable();
            $table->string('cover_photo_path', 500)->nullable();
            $table->text('bio')->nullable();
            $table->string('location', 120)->nullable();
            $table->string('website', 300)->nullable();
            $table->date('birth_date')->nullable();
            $table->string('gender', 20)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_seen_at')->nullable();
            $table->softDeletes();

            $table->index(['is_active', 'username']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['is_active', 'username']);
            $table->dropColumn([
                'username', 'avatar_path', 'cover_photo_path', 'bio',
                'location', 'website', 'birth_date', 'gender',
                'is_active', 'last_seen_at', 'deleted_at',
            ]);
        });
    }
};
