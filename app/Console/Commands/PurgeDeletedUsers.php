<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * AUTH-07: accounts that have sat in the 30-day soft-delete grace period are
 * permanently purged (FK cascades clean relational rows; owned media files
 * are removed from the media disk).
 */
class PurgeDeletedUsers extends Command
{
    protected $signature = 'zocial:purge-deleted {--days=30 : Grace period in days} {--dry-run}';

    protected $description = 'Permanently delete accounts soft-deleted longer than the grace period';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $threshold = now()->subDays($days);
        $purged = 0;
        $mediaBytes = 0;

        User::onlyTrashed()
            ->where('deleted_at', '<', $threshold)
            ->each(function (User $user) use (&$purged, &$mediaBytes): void {
                foreach (array_filter([$user->avatar_path, $user->cover_photo_path]) as $path) {
                    if (Storage::disk('media')->exists($path)) {
                        $mediaBytes += Storage::disk('media')->size($path);
                        Storage::disk('media')->delete($path);
                    }
                }

                if (! $this->option('dry-run')) {
                    $user->forceDelete();
                }
                $purged++;
            });

        $this->info(($this->option('dry-run') ? '[dry-run] ' : '')."purged {$purged} expired account(s), freed ~".round($mediaBytes / 1024).' KB media');

        return self::SUCCESS;
    }
}
