<?php

namespace App\Models;

use App\Enums\PostStatus;
use App\Enums\PublishStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Post extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'caption',
        'status',
        'scheduled_at',
        'published_at',
        'timezone',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'status' => PostStatus::class,
            'scheduled_at' => 'datetime',
            'published_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<PostMedia, $this>
     */
    public function media(): HasMany
    {
        return $this->hasMany(PostMedia::class)->orderBy('sort_order');
    }

    /**
     * @return HasMany<PostTarget, $this>
     */
    public function targets(): HasMany
    {
        return $this->hasMany(PostTarget::class);
    }

    public function firstMedia(): ?PostMedia
    {
        return $this->media->first();
    }

    public function hasVideo(): bool
    {
        return $this->media->contains(fn (PostMedia $media) => $media->type === 'video');
    }

    public function isEditable(): bool
    {
        return $this->status->isEditable();
    }

    public function isScheduled(): bool
    {
        return $this->status === PostStatus::Scheduled;
    }

    /**
     * Recalculate the aggregate status from the individual target statuses.
     */
    public function refreshStatus(): void
    {
        $statuses = $this->targets()->get()->map(fn (PostTarget $target) => $target->status);

        if ($statuses->isEmpty()) {
            return;
        }

        $published = $statuses->filter(fn (PublishStatus $status) => $status === PublishStatus::Published)->count();
        $failed = $statuses->filter(fn (PublishStatus $status) => $status === PublishStatus::Failed)->count();
        $finished = $statuses->filter(fn (PublishStatus $status) => $status->isFinal())->count();

        if ($finished < $statuses->count()) {
            $this->status = PostStatus::Publishing;
        } elseif ($published === 0) {
            $this->status = PostStatus::Failed;
        } elseif ($failed > 0) {
            $this->status = PostStatus::Partial;
        } else {
            $this->status = PostStatus::Published;
            $this->published_at ??= now();
        }

        $this->save();
    }

    /**
     * @param  Builder<Post>  $query
     */
    public function scopeOwnedBy(Builder $query, User $user): void
    {
        $query->where('user_id', $user->id);
    }

    /**
     * @param  Builder<Post>  $query
     */
    public function scopeDueForPublishing(Builder $query): void
    {
        $query->where('status', PostStatus::Scheduled)
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', now());
    }
}
