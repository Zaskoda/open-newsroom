<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Metric extends Model
{
    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['observed_at' => 'datetime', 'value' => 'float'];

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /** Insert or update one reading (unique per source/name/location/time). */
    public static function record(string $source, string $name, float $value, $observedAt, ?int $locationId = null): void
    {
        static::updateOrCreate(
            ['source_key' => $source, 'name' => $name, 'location_id' => $locationId, 'observed_at' => $observedAt],
            ['value' => $value],
        );
    }
}
