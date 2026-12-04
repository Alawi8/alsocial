<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PostAnalytics extends Model
{
    protected $table = 'post_analytics';

    protected $fillable = [
        'post_target_id',
        'impressions',
        'reach',
        'reactions',
        'comments',
        'shares',
        'clicks',
        'source',
        'fetched_at',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'impressions' => 'integer',
            'reach' => 'integer',
            'reactions' => 'integer',
            'comments' => 'integer',
            'shares' => 'integer',
            'clicks' => 'integer',
            'fetched_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    /**
     * @return BelongsTo<PostTarget, $this>
     */
    public function postTarget(): BelongsTo
    {
        return $this->belongsTo(PostTarget::class);
    }

    /**
     * @return array<string, int>
     */
    public function metrics(): array
    {
        return [
            'impressions' => $this->impressions,
            'reach' => $this->reach,
            'reactions' => $this->reactions,
            'comments' => $this->comments,
            'shares' => $this->shares,
            'clicks' => $this->clicks,
        ];
    }
}
