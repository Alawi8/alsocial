<?php

namespace App\Enums;

enum SocialProvider: string
{
    case Facebook = 'facebook';
    case LinkedInPersonal = 'linkedin_personal';
    case LinkedInCompany = 'linkedin_company';

    /**
     * Human readable label (translated).
     */
    public function label(): string
    {
        return __('accounts.providers.'.$this->value);
    }

    /**
     * The OAuth driver used by Laravel Socialite.
     */
    public function driver(): string
    {
        return match ($this) {
            self::Facebook => 'facebook',
            self::LinkedInPersonal, self::LinkedInCompany => 'linkedin',
        };
    }

    /**
     * The kind of account behind the connection.
     */
    public function accountType(): string
    {
        return match ($this) {
            self::Facebook => 'page',
            self::LinkedInPersonal => 'profile',
            self::LinkedInCompany => 'organization',
        };
    }

    public function supportsVideo(): bool
    {
        return $this === self::Facebook;
    }

    public function supportsImages(): bool
    {
        return true;
    }

    /**
     * Maximum caption length allowed by the platform API.
     */
    public function maxCaptionLength(): int
    {
        return match ($this) {
            self::Facebook => 63206,
            self::LinkedInPersonal, self::LinkedInCompany => 3000,
        };
    }

    /**
     * Tailwind classes used for the provider chip.
     */
    public function badgeClasses(): string
    {
        return match ($this) {
            self::Facebook => 'bg-blue-50 text-blue-700 ring-blue-600/20',
            self::LinkedInPersonal, self::LinkedInCompany => 'bg-sky-50 text-sky-700 ring-sky-600/20',
        };
    }

    public function shortName(): string
    {
        return match ($this) {
            self::Facebook => 'Facebook',
            self::LinkedInPersonal, self::LinkedInCompany => 'LinkedIn',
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
