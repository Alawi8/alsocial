<?php

namespace App\Enums;

enum SocialProvider: string
{
    case Facebook = 'facebook';
    case Instagram = 'instagram';
    case Threads = 'threads';
    case LinkedInPersonal = 'linkedin_personal';
    case LinkedInCompany = 'linkedin_company';
    case YouTube = 'youtube';
    case Pinterest = 'pinterest';

    /**
     * Human readable label (translated).
     */
    public function label(): string
    {
        return __('accounts.providers.'.$this->value);
    }

    /**
     * The OAuth driver: Socialite ("facebook") or a dedicated client.
     */
    public function driver(): string
    {
        return match ($this) {
            self::Facebook => 'facebook',
            self::Instagram => 'instagram',
            self::Threads => 'threads',
            self::LinkedInPersonal, self::LinkedInCompany => 'linkedin',
            self::YouTube => 'youtube',
            self::Pinterest => 'pinterest',
        };
    }

    /**
     * The kind of account behind the connection.
     */
    public function accountType(): string
    {
        return match ($this) {
            self::Facebook => 'page',
            self::Instagram => 'business',
            self::Threads => 'profile',
            self::LinkedInPersonal => 'profile',
            self::LinkedInCompany => 'organization',
            self::YouTube => 'channel',
            self::Pinterest => 'boards',
        };
    }

    public function supportsVideo(): bool
    {
        return in_array($this, [self::Facebook, self::Instagram, self::YouTube], true);
    }

    public function supportsImages(): bool
    {
        return $this !== self::YouTube;
    }

    public function requiresVideo(): bool
    {
        return $this === self::YouTube;
    }

    public function requiresMedia(): bool
    {
        return in_array($this, [self::Instagram, self::Pinterest], true);
    }

    public function supportsTextOnly(): bool
    {
        return ! in_array($this, [self::YouTube, self::Instagram, self::Pinterest], true);
    }

    /**
     * Maximum caption length allowed by the platform API.
     */
    public function maxCaptionLength(): int
    {
        return match ($this) {
            self::Facebook => 63206,
            self::Instagram => 2200,
            self::Threads => 500,
            self::LinkedInPersonal, self::LinkedInCompany => 3000,
            self::YouTube => 5000,
            self::Pinterest => 500,
        };
    }

    /**
     * Tailwind classes used for the provider chip.
     */
    public function badgeClasses(): string
    {
        return match ($this) {
            self::Facebook => 'bg-blue-50 text-blue-700 ring-blue-600/20',
            self::Instagram => 'bg-fuchsia-50 text-fuchsia-700 ring-fuchsia-600/20',
            self::Threads => 'bg-slate-100 text-slate-800 ring-slate-500/20',
            self::LinkedInPersonal, self::LinkedInCompany => 'bg-sky-50 text-sky-700 ring-sky-600/20',
            self::YouTube => 'bg-rose-50 text-rose-700 ring-rose-600/20',
            self::Pinterest => 'bg-red-50 text-red-700 ring-red-600/20',
        };
    }

    public function shortName(): string
    {
        return match ($this) {
            self::Facebook => 'Facebook',
            self::Instagram => 'Instagram',
            self::Threads => 'Threads',
            self::LinkedInPersonal, self::LinkedInCompany => 'LinkedIn',
            self::YouTube => 'YouTube',
            self::Pinterest => 'Pinterest',
        };
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Providers that can be connected through the UI today.
     *
     * @return array<int, self>
     */
    public static function connectable(): array
    {
        return self::cases();
    }
}
