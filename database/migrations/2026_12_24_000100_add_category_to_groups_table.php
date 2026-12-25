<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TASK-140: group categories for the discovery filter. Free-form values are
 * validated against Group::CATEGORIES at the form level, not the DB level.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('groups', function (Blueprint $table) {
            $table->string('category', 60)->nullable()->after('privacy');
            $table->index(['privacy', 'category', 'members_count']);
        });
    }

    public function down(): void
    {
        Schema::table('groups', function (Blueprint $table) {
            $table->dropIndex(['privacy', 'category', 'members_count']);
            $table->dropColumn('category');
        });
    }
};
