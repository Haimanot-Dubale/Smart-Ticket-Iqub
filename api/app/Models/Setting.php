<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['value' => 'encrypted:array'];
    }

    public static function read(string $key, array $default = []): array
    {
        try {
            return static::where('key', $key)->first()?->value ?? $default;
        } catch (\Illuminate\Contracts\Encryption\DecryptException $e) {
            // The APP_KEY changed after this was saved: treat as not set instead of crashing a sale or a draw.
            report($e);

            return $default;
        }
    }

    public static function write(string $key, array $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
    }
}
