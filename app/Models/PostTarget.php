<?php

namespace App\Models;

use App\Enums\PublishStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PostTarget extends Model
{
    use HasFactory;

    public const MAX_ATTEMPTS = 3;

    protected $fillable = [
        'post_id',
        'social_account_id',
        'status',
        'external_post_id',
        'external_url',
        'error_message',
        'attempts',
        'published_at',
        'last_attempted_at',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'status' => PublishStatus::class,
            'meta' => 'array',
            'published_at' => 'datetime',
            'last_attempted_at' => 'datetime',
            'attempts' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Post, $this>
     */
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    /**
     * @return BelongsTo<SocialAccount, $this>
     */
    public function socialAccount(): BelongsTo
    {
        return $this->belongsTo(SocialAccount::class);
    }

    /**
     * @return HasMany<PublishingLog, $this>
     */
    public function logs(): HasMany
    {
        return $this->hasMany(PublishingLog::class)->latest('id');
    }

    /**
     * @return HasOne<PostAnalytics, $this>
     */
    public function analytics(): HasOne
    {
        return $this->hasOne(PostAnalytics::class)->latestOfMany('fetched_at');
    }

    public function canRetry(): bool
    {
        return $this->status === PublishStatus::Failed && $this->attempts < self::MAX_ATTEMPTS;
    }

    public function isPublished(): bool
    {
        return $this->status === PublishStatus::Published;
    }

    public function displayName(): string
    {
        return $this->socialAccount?->name ?? '—';
    }

    /**
     * @param  Builder<PostTarget>  $query
     */
    public function scopeFailed(Builder $query): void
    {
        $query->where('status', PublishStatus::Failed);
    }
}
