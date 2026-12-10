<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Key/value settings a platform admin can change without a deployment.
 */
class PlatformSetting extends Model
{
    private const CACHE_KEY = 'platform_settings.all';

    protected $guarded = [];

    /**
     * @return array<string, string|null>
     */
    public static function snapshot(): array
    {
        if (! Schema::hasTable('platform_settings')) {
            return [];
        }

        return Cache::remember(self::CACHE_KEY, 300, fn (): array => static::query()
            ->pluck('value', 'key')
            ->all());
    }

    public static function read(string $key, ?string $default = null): ?string
    {
        return static::snapshot()[$key] ?? $default;
    }

    /**
     * @param  array<string, string|int|bool|null>  $values
     */
    public static function write(array $values): void
    {
        foreach ($values as $key => $value) {
            static::query()->updateOrCreate(
                ['key' => $key],
                ['value' => $value === null ? null : (string) (is_bool($value) ? (int) $value : $value)],
            );
        }

        Cache::forget(self::CACHE_KEY);
    }
}
