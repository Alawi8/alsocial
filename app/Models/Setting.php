<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    protected $fillable = ['group', 'key', 'value', 'type', 'label'];

    public static function get(string $key, mixed $default = null): mixed
    {
        return Cache::rememberForever('settings.'.$key, function () use ($key, $default) {
            $setting = static::query()->where('key', $key)->first();

            if ($setting === null) {
                return $default;
            }

            return match ($setting->type) {
                'bool' => (bool) $setting->value,
                'int' => (int) $setting->value,
                'json' => json_decode((string) $setting->value, true),
                default => $setting->value,
            };
        });
    }

    public static function bool(string $key, bool $default = false): bool
    {
        return (bool) static::get($key, $default);
    }

    public static function set(string $key, mixed $value, string $type = 'bool', string $group = 'general'): void
    {
        $stored = match ($type) {
            'bool' => $value ? '1' : '0',
            'json' => json_encode($value),
            default => (string) $value,
        };

        static::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $stored, 'type' => $type, 'group' => $group],
        );

        Cache::forget('settings.'.$key);
    }

    /**
     * @return array<string, bool>
     */
    public static function booleans(): array
    {
        return static::query()
            ->where('type', 'bool')
            ->pluck('value', 'key')
            ->map(fn ($value) => (bool) $value)
            ->all();
    }

    public static function flush(): void
    {
        foreach (static::query()->pluck('key') as $key) {
            Cache::forget('settings.'.$key);
        }
    }
}
