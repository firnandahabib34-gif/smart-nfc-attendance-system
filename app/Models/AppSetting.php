<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class AppSetting extends Model
{
    public const DEFAULTS = [
        'campus_name' => 'Politeknik Negeri Batam',
        'schedule_open_early_minutes' => 20,
        'schedule_late_minutes' => 15,
        'schedule_checkout_early_minutes' => 20,
        'schedule_checkout_grace_minutes' => 30,
        'schedule_cooldown_seconds' => 60,
    ];

    protected $table = 'app_settings';

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'key',
        'value',
    ];

    public static function getValue(string $key, mixed $default = null): mixed
    {
        $fallback = $default ?? (self::DEFAULTS[$key] ?? null);

        if (! Schema::hasTable('app_settings')) {
            return $fallback;
        }

        $value = static::query()->whereKey($key)->value('value');

        return $value !== null && $value !== '' ? $value : $fallback;
    }

    public static function getInt(string $key, ?int $default = null): int
    {
        return max(0, (int) static::getValue($key, $default ?? (self::DEFAULTS[$key] ?? 0)));
    }

    public static function setMany(array $values): void
    {
        foreach ($values as $key => $value) {
            static::query()->updateOrCreate(
                ['key' => $key],
                ['value' => (string) $value],
            );
        }
    }

    public static function scheduleConfig(): array
    {
        return [
            'campus_name' => (string) static::getValue('campus_name'),
            'schedule_open_early_minutes' => static::getInt('schedule_open_early_minutes'),
            'schedule_late_minutes' => static::getInt('schedule_late_minutes'),
            'schedule_checkout_early_minutes' => static::getInt('schedule_checkout_early_minutes'),
            'schedule_checkout_grace_minutes' => static::getInt('schedule_checkout_grace_minutes'),
            'schedule_cooldown_seconds' => static::getInt('schedule_cooldown_seconds'),
        ];
    }
}
