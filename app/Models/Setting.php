<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Key/value switches set from the admin page. */
class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = ['value' => 'json'];

    public static function get(string $key, mixed $default = null): mixed
    {
        return static::find($key)?->value ?? $default;
    }

    public static function put(string $key, mixed $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
    }

    /** Is the newsroom "on"? When off, nothing is crawled and no scheduled AI work runs; the web pages still work. */
    public static function systemOn(): bool
    {
        return (bool) static::get('system_on', true);
    }
}
