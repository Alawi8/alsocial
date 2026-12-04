<?php

namespace App\Enums;

enum PostStatus: string
{
    case Draft = 'draft';
    case Scheduled = 'scheduled';
    case Publishing = 'publishing';
    case Published = 'published';
    case Partial = 'partial';
    case Failed = 'failed';

    public function label(): string
    {
        return __('posts.status.'.$this->value);
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Draft => 'bg-slate-100 text-slate-700 ring-slate-500/20',
            self::Scheduled => 'bg-amber-50 text-amber-700 ring-amber-600/20',
            self::Publishing => 'bg-indigo-50 text-indigo-700 ring-indigo-600/20',
            self::Published => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
            self::Partial => 'bg-orange-50 text-orange-700 ring-orange-600/20',
            self::Failed => 'bg-rose-50 text-rose-700 ring-rose-600/20',
        };
    }

    public function isEditable(): bool
    {
        return in_array($this, [self::Draft, self::Scheduled, self::Partial, self::Failed], true);
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
