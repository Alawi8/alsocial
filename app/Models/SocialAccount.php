<?php

namespace App\Models;

use App\Enums\SocialProvider;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class SocialAccount extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'provider',
        'provider_account_id',
        'name',
        'username',
        'avatar_url',
        'account_type',
        'status',
        'token_expires_at',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'provider' => SocialProvider::class,
            'meta' => 'array',
            'token_expires_at' => 'datetime',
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
     * @return HasOne<SocialAccountToken, $this>
     */
    public function token(): HasOne
    {
        return $this->hasOne(SocialAccountToken::class)->latestOfMany();
    }

    /**
     * @return HasMany<PostTarget, $this>
     */
    public function postTargets(): HasMany
    {
        return $this->hasMany(PostTarget::class);
    }

    public function isConnected(): bool
    {
        return $this->status === 'connected';
    }

    public function isTokenExpired(): bool
    {
        return $this->token_expires_at !== null && $this->token_expires_at->isPast();
    }

    public function initials(): string
    {
        $name = trim((string) $this->name);

        return $name === '' ? '?' : mb_substr($name, 0, 2);
    }

    /**
     * @param  Builder<SocialAccount>  $query
     */
    public function scopeConnected(Builder $query): void
    {
        $query->where('status', 'connected');
    }

    /**
     * @param  Builder<SocialAccount>  $query
     */
    public function scopeOwnedBy(Builder $query, User $user): void
    {
        $query->where('user_id', $user->id);
    }
}
