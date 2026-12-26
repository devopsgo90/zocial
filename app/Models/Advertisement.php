<?php

namespace App\Models;

use App\Enums\AdFormat;
use App\Enums\AdPlacement;
use App\Enums\AdState;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * An advertisement creatable in the owner portal (plan B.6).
 *
 * There is no stored status column: state is derived from is_active and the
 * start/end timestamps at read time, so scheduling cannot be missed by a
 * stalled scheduler. `eligible()` is the query-time delivery predicate.
 */
#[Fillable([
        'title',
        'description',
        'format',
        'placement',
        'media_path',
        'mime_type',
        'file_size',
        'width',
        'height',
        'duration_seconds',
        'destination_url',
        'starts_at',
        'ends_at',
        'is_active',
    ])]
class Advertisement extends Model
{
    use SoftDeletes;

    protected $table = 'advertisements';

    protected function casts(): array
    {
        return [
            'format' => AdFormat::class,
            'placement' => AdPlacement::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
            'file_size' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'duration_seconds' => 'integer',
        ];
    }

    /**
     * Derived lifecycle: Paused (inactive) > Scheduled (not started) >
     * Expired (ended) > Running (live now). The end boundary is exclusive —
     * an ad ending exactly now is Expired — matching scopeEligible.
     */
    protected function state(): Attribute
    {
        return Attribute::get(fn (): AdState => $this->deriveState());
    }

    public function deriveState(): AdState
    {
        if (! $this->is_active) {
            return AdState::Paused;
        }

        $now = now();

        if ($this->starts_at === null || $this->starts_at->isFuture()) {
            return AdState::Scheduled;
        }

        if ($this->ends_at !== null && $this->ends_at->lessThanOrEqualTo(now())) {
            return AdState::Expired;
        }

        return AdState::Running;
    }

    public function isScheduled(): bool
    {
        return $this->state === AdState::Scheduled;
    }

    public function isRunning(): bool
    {
        return $this->state === AdState::Running;
    }

    public function isExpired(): bool
    {
        return $this->state === AdState::Expired;
    }

    public function isPaused(): bool
    {
        return $this->state === AdState::Paused;
    }

    /**
     * Query-time delivery eligibility: active, started, and not ended.
     * Ends in the future or null both count as running; the boundary is
     * exclusive (an ad ending exactly now is no longer eligible).
     */
    public function scopeEligible(Builder $query, ?Carbon $now = null): void
    {
        $now ??= now();

        $query->where('is_active', true)
            ->where('starts_at', '<=', $now)
            ->where(function (Builder $query) use ($now) {
                $query->whereNull('ends_at')
                    ->orWhere('ends_at', '>', $now);
            });
    }

    public function scopeForPlacement(Builder $query, AdPlacement|string $placement): void
    {
        $query->where('placement', $placement instanceof AdPlacement ? $placement->value : $placement);
    }

    public function stats(): HasMany
    {
        return $this->hasMany(AdDailyStat::class);
    }
}