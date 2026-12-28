<?php

namespace App\Services;

use App\Jobs\ModerateContent;
use App\Models\Comment;
use App\Models\ContentModeration;
use App\Models\Event;
use App\Models\ModerationEvent;
use App\Models\Post;
use App\Notifications\ModerationStatus;
use App\Services\Moderation\Category;
use App\Services\Moderation\ImageProvider;
use App\Services\Moderation\ModerationDecision;
use App\Services\Moderation\ModerationInput;
use App\Services\Moderation\ModerationPipeline;
use App\Services\Moderation\ModerationResult;
use App\Services\Moderation\ModerationSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Single submission/decision funnel for posts, group posts, shares and comments.
 *
 * Lifecycle:
 *  - submit(): new content. Text-only is decided in-request (safe text goes
 *    live immediately, hits/errors are flagged for the owner). Content with
 *    media is queued (ModerateContent) because image/video work must not
 *    block the request.
 *  - resubmit(): an edit. Always back to pending, then inline or queued.
 *  - processMedia(): the job body. Idempotent; never overrides an owner
 *    decision and never approves when a provider throws.
 *  - review(): owner decision from the moderation console (applies to
 *    approved/rejected/removed only, never pending).
 *  - flagStale(): fail-closed sweep for items the queue never reached.
 */
class ModerationService
{
    public function __construct(
        private readonly ModerationPipeline $pipeline,
        private readonly ContentCounter $counter,
    ) {}

    public function submit(Post|Comment|Event $item): void
    {
        if ($this->isBypassedVideoPost($item)) {
            $this->approveWithoutReview($item, 'owner policy: no moderation for videohype video posts');

            return;
        }

        $this->prepare($item, reset: false);

        if ($this->hasMedia($item) && $this->mediaAnalysisActive()) {
            $this->dispatch($item);

            return;
        }

        // Immediate text-only decision. Owner policy (2026-12-26): content
        // that is NOT sensitive is simply published — no notification is
        // sent to the author, and none to the admin either (a clean decision
        // only lives in the moderation history). Notifications exist only
        // for flagged/rejected/removed outcomes and owner decisions.
        $this->decide($item);
    }

    public function resubmit(Post|Comment|Event $item): void
    {
        $this->prepare($item, reset: true);

        if ($item instanceof Comment) {
            // Removed from the visible count while pending.
            $this->counter->recalculateComments($item->post);
        }

        if ($this->hasMedia($item) && $this->mediaAnalysisActive()) {
            $this->dispatch($item);

            return;
        }

        $this->decide($item);
    }

    public function processMedia(string $type, int $id): void
    {
        $item = $this->find($type, $id);

        if ($item === null) {
            return;
        }

        try {
            $mod = $item->moderation;

            if ($mod === null || $mod->status !== ContentModeration::STATUS_PENDING) {
                return; // already decided (owner or another worker)
            }

            $this->decide($item);
        } catch (Throwable $e) {
            $this->flagError($item, $e->getMessage());
        }
    }

    /**
     * Owner decision. Only terminal statuses are accepted; pending items must
     * go through analysis (or the sweep) first.
     */
    public function review(Post|Comment|Event $item, string $status, ?string $note): void
    {
        if (! in_array($status, [
            ContentModeration::STATUS_APPROVED,
            ContentModeration::STATUS_REJECTED,
            ContentModeration::STATUS_REMOVED,
        ], true)) {
            throw new \InvalidArgumentException('Only approved, rejected or removed can be set by an owner.');
        }

        $mod = $item->moderation;

        if ($mod === null) {
            $mod = ContentModeration::create([
                'moderatable_type' => $item->getMorphClass(),
                'moderatable_id' => $item->getKey(),
                'status' => ContentModeration::STATUS_PENDING,
                'categories' => [],
                'risk_score' => 0.0,
                'decided_by_owner' => false,
            ]);
        }

        $event = match ($status) {
            ContentModeration::STATUS_APPROVED => ModerationEvent::EVENT_APPROVED,
            ContentModeration::STATUS_REJECTED => ModerationEvent::EVENT_REJECTED,
            default => ModerationEvent::EVENT_REMOVED,
        };

        DB::transaction(function () use ($item, $mod, $status, $note, $event) {
            $item->forceFill(['moderation_status' => $status])->save();

            $mod->fill([
                'status' => $status,
                'decided_by_owner' => true,
                'decision_note' => $note,
            ])->save();

            $mod->events()->create([
                'event' => $event,
                'payload' => ['note' => $note],
            ]);

            if ($item instanceof Comment) {
                $this->counter->recalculateComments($item->post);
            }
        });

        $message = match ($status) {
            ContentModeration::STATUS_APPROVED => 'Your content was approved.',
            ContentModeration::STATUS_REJECTED => 'Your content was rejected.',
            default => 'Your content was removed.',
        };

        Notifier::to($item->user, new ModerationStatus($item, $status, $message));
    }

    /**
     * Flag anything still pending longer than the configured window. Called
     * by the scheduled sweep so a stopped queue cannot leave content invisible
     * forever (fail closed).
     */
    public function flagStale(): int
    {
        $settings = ModerationSettings::load();
        $cutoff = now()->seconds($settings->pendingStaleSeconds);
        $flagged = 0;

        $pending = ContentModeration::query()
            ->where('status', ContentModeration::STATUS_PENDING)
            ->where('created_at', '<', $cutoff)
            ->limit(200)
            ->get();

        foreach ($pending as $mod) {
            $item = $mod->moderatable;

            if ($item === null) {
                continue;
            }

            $decided = DB::transaction(function () use ($item, $mod, $settings) {
                if ($item->moderation_status !== ContentModeration::STATUS_PENDING) {
                    return false;
                }

                $decision = ModerationDecision::flag(
                    [Category::ManualReview->value],
                    1.0,
                    'Pending longer than '.$settings->pendingStaleSeconds.' seconds',
                );

                $this->apply(
                    item: $item,
                    moderation: $mod->fresh(),
                    decision: $decision,
                    result: new ModerationResult([], 'sweep'),
                    previousStatus: ContentModeration::STATUS_PENDING,
                );

                return true;
            });

            if ($decided) {
                $flagged++;
            }
        }

        return $flagged;
    }

    private function decide(Post|Comment|Event $item): void
    {
        try {
            $input = $this->inputFor($item);
            $settings = ModerationSettings::load();
            $result = $this->pipeline->analyze($input, $settings);
            $decision = $this->pipeline->decide($result, $settings, $input);
        } catch (Throwable $e) {
            // Fail closed: a provider blow-up must never publish.
            $this->flagError($item, $e->getMessage());

            return;
        }

        $this->apply(
            item: $item,
            moderation: $item->moderation,
            decision: $decision,
            result: $result,
            previousStatus: $item->moderation?->status,
        );
    }

    private function apply(
        Post|Comment|Event $item,
        ?ContentModeration $moderation,
        ModerationDecision $decision,
        ModerationResult $result,
        ?string $previousStatus,
    ): void {
        $event = match (true) {
            $decision->status === ContentModeration::STATUS_APPROVED => ModerationEvent::EVENT_AUTO_SAFE,
            in_array(Category::ModerationError->value, $decision->categories, true) => ModerationEvent::EVENT_ERROR,
            default => ModerationEvent::EVENT_AUTO_FLAGGED,
        };

        DB::transaction(function () use ($item, $moderation, $decision, $result, $event, $previousStatus) {
            $item->forceFill(['moderation_status' => $decision->status])->save();

            $mod = $moderation ?? ContentModeration::create([
                'moderatable_type' => $item->getMorphClass(),
                'moderatable_id' => $item->getKey(),
                'status' => ContentModeration::STATUS_PENDING,
                'categories' => [],
                'risk_score' => 0.0,
                'decided_by_owner' => false,
            ]);

            $mod->fill([
                'status' => $decision->status,
                'categories' => $decision->categories,
                'risk_score' => round($decision->riskScore, 3),
                'provider' => $result->provider,
                'decided_by_owner' => false,
                'decision_note' => $decision->reason,
            ])->save();

            $mod->events()->create([
                'event' => $event,
                'payload' => [
                    'previous_status' => $previousStatus,
                    'categories' => $decision->categories,
                    'risk_score' => $decision->riskScore,
                    'provider' => $result->provider,
                    'reason' => $decision->reason,
                ],
            ]);

            if ($item instanceof Comment) {
                $this->counter->recalculateComments($item->post);
            }
        });

        // Owner policy (2026-12-26): an automatic APPROVED decision — content
        // that is not sensitive — is silent: no notification to the author,
        // none to the admin. Only problem outcomes (flagged, rejected,
        // removed, error) reach the author; the human review outcomes are
        // notified separately in review().
        if ($decision->status !== ContentModeration::STATUS_APPROVED) {
            $this->notifyAuthor($item, $decision);
        }
    }

    private function flagError(Post|Comment|Event $item, string $message): void
    {
        $mod = $item->moderation;

        if ($mod === null || $mod->status !== ContentModeration::STATUS_PENDING) {
            return;
        }

        $this->apply(
            item: $item,
            moderation: $mod,
            decision: ModerationDecision::flag(
                [Category::ModerationError->value],
                1.0,
                'Moderation failed: '.$message,
            ),
            result: new ModerationResult([], 'error', true, $message),
            previousStatus: $mod->status,
        );
    }

    /**
     * Owner policy: video posts from configured accounts are published without
     * automated moderation. Narrow by video type and explicit usernames only.
     */
    private function isBypassedVideoPost(Post|Comment|Event $item): bool
    {
        if (! $item instanceof Post || $item->type !== 'video') {
            return false;
        }

        $usernames = (array) config('admin.moderation.bypass_video_usernames', []);

        return $usernames !== []
            && $item->user?->username !== null
            && in_array($item->user->username, $usernames, true);
    }

    private function approveWithoutReview(Post $item, string $reason): void
    {
        DB::transaction(function () use ($item, $reason) {
            $item->forceFill(['moderation_status' => Post::MODERATION_APPROVED])->save();

            $mod = $item->moderation;

            if ($mod === null) {
                $mod = ContentModeration::create([
                    'moderatable_type' => $item->getMorphClass(),
                    'moderatable_id' => $item->getKey(),
                    'status' => ContentModeration::STATUS_APPROVED,
                    'categories' => [],
                    'risk_score' => 0.0,
                    'decided_by_owner' => false,
                    'decision_note' => $reason,
                ]);
            } elseif ($mod->status === ContentModeration::STATUS_APPROVED) {
                return;
            } else {
                $mod->update([
                    'status' => ContentModeration::STATUS_APPROVED,
                    'categories' => [],
                    'risk_score' => 0.0,
                    'decided_by_owner' => false,
                    'decision_note' => $reason,
                ]);
            }

            $mod->events()->create([
                'event' => ModerationEvent::EVENT_AUTO_SAFE,
                'payload' => ['reason' => $reason],
            ]);
        });

        Log::info('moderation bypassed for video post', [
            'post_id' => $item->getKey(),
            'user_id' => $item->user_id,
        ]);
    }

    private function prepare(Post|Comment|Event $item, bool $reset): void
    {
        $mod = $item->moderation;

        if ($mod === null) {
            $mod = ContentModeration::create([
                'moderatable_type' => $item->getMorphClass(),
                'moderatable_id' => $item->getKey(),
                'status' => ContentModeration::STATUS_PENDING,
                'categories' => [],
                'risk_score' => 0.0,
                'decided_by_owner' => false,
            ]);

            $mod->events()->create([
                'event' => ModerationEvent::EVENT_SUBMITTED,
                'payload' => [
                    'content_type' => $item->getMorphClass(),
                    'content_id' => $item->getKey(),
                    'resubmit' => false,
                ],
            ]);
        } elseif ($reset) {
            $mod->update([
                'status' => ContentModeration::STATUS_PENDING,
                'categories' => [],
                'risk_score' => 0.0,
                'provider' => null,
                'decided_by_owner' => false,
                'decision_note' => null,
            ]);

            $mod->events()->create([
                'event' => ModerationEvent::EVENT_SUBMITTED,
                'payload' => [
                    'content_type' => $item->getMorphClass(),
                    'content_id' => $item->getKey(),
                    'resubmit' => true,
                ],
            ]);
        }

        $item->forceFill(['moderation_status' => ContentModeration::STATUS_PENDING])->save();
        $item->setRelation('moderation', $mod);
    }

    private function dispatch(Post|Comment|Event $item): void
    {
        ModerateContent::dispatch($item instanceof Post ? 'post' : 'comment', $item->getKey());
    }

    private function find(string $type, int $id): Post|Comment|Event|null
    {
        $model = match ($type) {
            'post' => Post::class,
            'comment' => Comment::class,
            'event' => Event::class,
            default => null,
        };

        // CRITICAL: queue/CLI contexts have no authenticated author, and the
        // published-content global scope hides EXACTLY the pending rows this
        // job must resolve — a bare find() returned null and the media job
        // silently no-oped (observed live in production). Bypass the scope
        // explicitly, same as the admin read paths.
        return $model === null
            ? null
            : $model::withoutGlobalScope($model::GLOBAL_SCOPE)->find($id);
    }

    private function hasMedia(Post|Comment|Event $item): bool
    {
        return $item instanceof Post && $item->media()->exists();
    }

    /**
     * Media is only held for a job when something can actually analyze it:
     * the strict hold-all-media toggle, a configured image model, or an
     * enabled external provider. Otherwise text rules decide in-request and
     * clean media publishes immediately (owner policy 2026-12-25).
     */
    private function mediaAnalysisActive(): bool
    {
        $settings = ModerationSettings::load();

        if ($settings->holdAllMedia || ImageProvider::classifierActive()) {
            return true;
        }

        return $settings->externalProvider === 'enabled';
    }

    private function inputFor(Post|Comment|Event $item): ModerationInput
    {
        // S2: events carry their analysable copy in title/description/location.
        $text = match (true) {
            $item instanceof Post => (string) $item->content,
            $item instanceof Event => $item->moderatedText(),
            default => (string) $item->body,
        };
        $media = [];

        if ($item instanceof Post) {
            foreach ($item->media()->get() as $medium) {
                if ($medium->file_path === null || $medium->file_path === '') {
                    continue;
                }

                $media[] = [
                    'path' => $medium->file_path,
                    'type' => $medium->file_type === 'video' ? 'video' : 'image',
                ];
            }
        }

        $urls = $this->extractUrls($text);
        $mentions = preg_match_all('/@\w{2,}/u', $text) ?: 0;

        return new ModerationInput(
            text: $text,
            media: $media,
            urls: $urls,
            linkCount: count($urls),
            mentionCount: $mentions,
            isDuplicate: $this->isDuplicate($item, $text),
        );
    }

    /**
     * @return list<string>
     */
    private function extractUrls(string $text): array
    {
        $text = trim($text);

        if ($text === '') {
            return [];
        }

        preg_match_all('/\bhttps?:\/\/[^\s<>"\)]+/i', $text, $matches);
        $urls = array_map(
            fn (string $url): string => rtrim($url, '.,;:!?)'),
            $matches[0] ?? [],
        );

        if ($urls === []) {
            // Bare domains (bit.ly/xx, example.com/path) without a scheme.
            preg_match_all(
                '/\b(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+(?:com|net|org|co\.id|id|info|xyz|link|click|gg|io|ly)\b(?:\/[^\s<>"]*)?/i',
                $text,
                $bare,
            );
            $urls = $bare[0] ?? [];
        }

        return array_values(array_unique($urls));
    }

    private function isDuplicate(Post|Comment|Event $item, string $text): bool
    {
        $normalized = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $text) ?? ''));

        if ($normalized === '') {
            return false;
        }

        $column = match (true) {
            $item instanceof Post => 'content',
            $item instanceof Event => 'description',
            default => 'body',
        };

        return $item::withoutGlobalScope(Post::GLOBAL_SCOPE)
            ->where('user_id', $item->user_id)
            ->where('id', '!=', $item->getKey())
            ->where('created_at', '>=', now()->subMinutes(10))
            ->where($column, $text)
            ->exists();
    }

    private function notifyAuthor(Post|Comment|Event $item, ModerationDecision $decision): void
    {
        $user = $item->user;

        if ($user === null) {
            return;
        }

        $message = match ($decision->status) {
            ContentModeration::STATUS_APPROVED => 'Your content was approved.',
            ContentModeration::STATUS_REJECTED => 'Your content was rejected.',
            ContentModeration::STATUS_REMOVED => 'Your content was removed.',
            default => 'Your content was flagged for review. The owner will take a look.',
        };

        Notifier::to($user, new ModerationStatus($item, $decision->status, $message));
    }
}
