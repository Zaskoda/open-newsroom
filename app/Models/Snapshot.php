<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Snapshot extends Model
{
    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['data' => 'array', 'fetched_at' => 'datetime'];

    public static function put(string $source, string $key, array $data): void
    {
        static::updateOrCreate(['source_key' => $source, 'key' => $key], ['data' => $data, 'fetched_at' => now()]);
    }

    public static function get(string $source, string $key): ?self
    {
        return static::where('source_key', $source)->where('key', $key)->first();
    }
}
