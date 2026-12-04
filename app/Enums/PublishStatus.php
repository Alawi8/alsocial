<?php

namespace App\Enums;

enum PublishStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Published = 'published';
    case Failed = 'failed';
    case Skipped = 'skipped';

    public function label(): string
    {
        return __('posts.target_status.'.$this->value);
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Pending => 'bg-slate-100 text-slate-700 ring-slate-500/20',
            self::Processing => 'bg-indigo-50 text-indigo-700 ring-indigo-600/20',
            self::Published => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
            self::Failed => 'bg-rose-50 text-rose-700 ring-rose-600/20',
            self::Skipped => 'bg-slate-100 text-slate-500 ring-slate-500/20',
        };
    }

    public function isFinal(): bool
    {
        return in_array($this, [self::Published, self::Failed, self::Skipped], true);
    }

    public function canRetry(): bool
    {
        return $this === self::Failed;
    }
}
