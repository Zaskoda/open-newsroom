<?php

namespace App\Support;

use App\Models\Baseline;
use App\Models\Metric;
use Illuminate\Support\Collection;

/**
 * Measured streams over time, with their normal range. Every stream lives in `metrics` (name, place, value, time);
 * ComputeBaselines learns each one's usual value and spread (overall, and per UTC hour where there is enough data),
 * so "unusual" is worked out the same way for wave height, river flow, spot counts or prices, and every chart can
 * draw its normal band.
 */
class Series
{
    public static function record(string $source, string $name, float $value, ?int $locationId = null, $at = null): void
    {
        $at ??= now();
        Metric::firstOrCreate(['source_key' => $source, 'name' => $name, 'location_id' => $locationId, 'observed_at' => $at], ['value' => $value]);
    }

    /** The baseline for a stream: the hour's when we have one, else the all-day one. */
    public static function baseline(string $name, ?int $locationId = null, ?int $hour = null): ?Baseline
    {
        $q = fn () => Baseline::where('name', $name)->where('location_id', $locationId);

        return ($hour !== null ? $q()->where('hour', $hour)->first() : null) ?? $q()->whereNull('hour')->first();
    }

    /** How unusual a value is: standard deviations from normal (null while we are still learning). */
    public static function z(string $name, float $value, ?int $locationId = null, ?int $hour = null): ?float
    {
        $b = self::baseline($name, $locationId, $hour ?? (int) now()->utc()->format('G'));
        if (! $b || $b->n < 24) {
            return null;
        }

        return ($value - $b->mean) / max($b->sd, abs($b->mean) * 0.02, 1e-9);
    }

    /** Points for a chart plus its normal band: ['points' => [[ts, v]…], 'band' => [p10, p90] | null, 'mean' => …]. */
    public static function chart(string $name, ?int $locationId = null, int $hours = 72): array
    {
        $pts = Metric::where('name', $name)->where('location_id', $locationId)->where('observed_at', '>=', now()->subHours($hours))
            ->orderBy('observed_at')->get(['value', 'observed_at'])->map(fn ($m) => [$m->observed_at->getTimestamp(), round($m->value, 3)])->all();
        $b = self::baseline($name, $locationId);

        return ['points' => $pts, 'band' => $b && $b->n >= 24 ? [round($b->p10, 3), round($b->p90, 3)] : null, 'mean' => $b?->mean];
    }

    /** The latest value of a stream (and when). */
    public static function latest(string $name, ?int $locationId = null): ?Metric
    {
        return Metric::where('name', $name)->where('location_id', $locationId)->latest('observed_at')->first();
    }

    /** The streams that have a baseline, for the Status page. */
    public static function learned(): Collection
    {
        return Baseline::whereNull('hour')->get(['name', 'location_id', 'n', 'computed_at']);
    }
}
