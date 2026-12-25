<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One day of impressions/clicks for an advertisement (plan B.2/B.6).
 *
 * The table has no timestamps: the date column is the natural key with the
 * advertisement, and TASK-241 upserts counters into it.
 */
#[Fillable(['advertisement_id', 'date', 'impressions', 'clicks'])]
class AdDailyStat extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'impressions' => 'integer',
            'clicks' => 'integer',
        ];
    }

    public function advertisement(): BelongsTo
    {
        return $this->belongsTo(Advertisement::class);
    }
}