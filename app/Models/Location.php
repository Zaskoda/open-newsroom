<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Location extends Model
{
    protected $guarded = [];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
        'is_home' => 'boolean',
        'is_active' => 'boolean',
        'webcams' => 'array',
        'profile' => 'array',
    ];

    public const LAYERS = ['here' => 'Here', 'regular' => 'Regulars', 'favorite' => 'Favorites', 'noticed' => 'Noticed'];

    public const KINDS = ['city' => 'City', 'hub' => 'Hub', 'community' => 'Community', 'outdoors' => 'Outdoors', 'region' => 'Region'];

    /** Active locations: Here first, then by layer, then in display order. */
    public function scopeOrdered(Builder $q): Builder
    {
        return $q->where('is_active', true)->orderByDesc('is_home')
            ->orderByRaw("case layer when 'here' then 0 when 'regular' then 1 when 'favorite' then 2 else 3 end")
            ->orderBy('sort_order')->orderBy('name');
    }

    /** Here + Regulars: the places that get warnings, alerts and daily attention. */
    public function scopeWatched(Builder $q): Builder
    {
        return $q->ordered()->whereIn('layer', ['here', 'regular']);
    }

    public function hub()
    {
        return $this->belongsTo(Location::class, 'hub_id');
    }

    /** Names to look for in headlines: the place, its aliases, and (for small places) its hub. */
    public function newsNames(): array
    {
        return array_values(array_filter(array_merge([$this->name], array_map('trim', explode(',', (string) $this->aliases)))));
    }

    public function metrics(): HasMany
    {
        return $this->hasMany(Metric::class);
    }
}
