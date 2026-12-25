<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        // GIN full-text indexes for search & discovery (Phase 10).
        DB::statement("CREATE INDEX posts_content_fts ON posts USING gin (to_tsvector('english', coalesce(content, '')))");
        DB::statement("CREATE INDEX users_name_fts ON users USING gin (to_tsvector('english', coalesce(name, '') || ' ' || coalesce(username, '')))");
        DB::statement("CREATE INDEX groups_name_fts ON groups USING gin (to_tsvector('english', coalesce(name, '') || ' ' || coalesce(description, '')))");
        DB::statement("CREATE INDEX comments_body_fts ON comments USING gin (to_tsvector('english', body))");

        // trigram-ish LIKE fallback for short prefixes
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
        DB::statement("CREATE INDEX users_name_trgm ON users USING gin (name gin_trgm_ops)");
        DB::statement("CREATE INDEX groups_name_trgm ON groups USING gin (name gin_trgm_ops)");
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        foreach (['users_name_trgm', 'groups_name_trgm', 'comments_body_fts', 'groups_name_fts', 'users_name_fts', 'posts_content_fts'] as $idx) {
            DB::statement("DROP INDEX IF EXISTS {$idx}");
        }
    }
};
