<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SocialAccountToken extends Model
{
    protected $fillable = [
        'social_account_id',
        'access_token',
        'refresh_token',
        'token_type',
        'scopes',
        'expires_at',
        'refreshed_at',
    ];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'scopes' => 'array',
            'expires_at' => 'datetime',
            'refreshed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<SocialAccount, $this>
     */
    public function socialAccount(): BelongsTo
    {
        return $this->belongsTo(SocialAccount::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function expiresSoon(int $minutes = 10): bool
    {
        return $this->expires_at !== null && $this->expires_at->lessThan(now()->addMinutes($minutes));
    }
}
