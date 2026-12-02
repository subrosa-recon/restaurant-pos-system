<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RestaurantSetting extends Model
{
    protected $fillable = ['key', 'value', 'group', 'type'];

    public static function getValue(string $key, mixed $default = null): mixed
    {
        $setting = static::query()->where('key', $key)->first();

        if ($setting === null) {
            return $default;
        }

        return match ($setting->type) {
            'boolean', 'bool' => filter_var($setting->value, FILTER_VALIDATE_BOOL),
            'integer', 'int' => (int) $setting->value,
            'float', 'decimal' => (float) $setting->value,
            'json', 'array' => json_decode((string) $setting->value, true, 512, JSON_THROW_ON_ERROR),
            default => $setting->value,
        };
    }

    public static function setValue(
        string $key,
        mixed $value,
        string $group = 'general',
        string $type = 'string',
    ): self {
        $serialized = match ($type) {
            'json', 'array' => json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'boolean', 'bool' => $value ? '1' : '0',
            default => is_scalar($value) || $value === null ? (string) $value : json_encode($value, JSON_THROW_ON_ERROR),
        };

        return static::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $serialized, 'group' => $group, 'type' => $type],
        );
    }
}
