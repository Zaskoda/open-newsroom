<?php

namespace App\Support;

use App\Models\Setting;
use Carbon\CarbonInterface;

/**
 * The planet's slow readings on the Broadcast (El Niño, coral heat stress, CO₂, Arctic sea ice: the "vitals", with the
 * Earth and systems note). They move over weeks, so they are told only when one has changed since it was last on air,
 * or once a week otherwise, on the first weekend edition (the owner: "it's been repeated in just about every episode"). What was aired, and when, is kept
 * in the setting `broadcast_vitals_aired`: ['at' => ISO time, 'values' => signature()].
 *
 * Changed means: El Niño's state or its season (a new monthly reading), the coral alert level, CO₂ by a whole ppm or
 * more, the Arctic ice's departure from normal by 0.25 million km² or more.
 */
class Vitals
{
    public const SETTING = 'broadcast_vitals_aired';


    /** The readings that matter, from the `planet/vitals` snapshot. */
    public static function signature(array $v): array
    {
        return array_filter([
            'enso' => isset($v['enso']['state']) ? $v['enso']['state'].'|'.($v['enso']['season'] ?? '') : null,
            'coral' => isset($v['coral']['level']) ? (int) $v['coral']['level'] : null,
            'co2' => isset($v['co2']['ppm']) ? round((float) $v['co2']['ppm'], 2) : null,
            'ice' => isset($v['ice_north']['anomaly']) ? round((float) $v['ice_north']['anomaly'], 3) : null,
        ], fn ($x) => $x !== null);
    }

    /** What changed since the readings last aired (names of the vitals), empty when nothing did. */
    public static function changed(array $now, array $then): array
    {
        $out = [];
        foreach ($now as $k => $x) {
            $was = $then[$k] ?? null;
            $moved = match ($k) {
                'co2' => $was === null || abs($x - $was) >= 1.0,
                'ice' => $was === null || abs($x - $was) >= 0.25,
                default => $was !== $x,
            };
            if ($moved) {
                $out[] = $k;
            }
        }

        return $out;
    }

    /**
     * Is it time to tell the vitals? Something changed since they last aired; otherwise once a week, on the first
     * weekend edition (the owner: "weekly is right, maybe that's a weekend thing"): a weekend day at home, and not yet told
     * since that weekend began.
     */
    public static function due(array $v, ?CarbonInterface $now = null): bool
    {
        $sig = self::signature($v);
        if (! $sig) {
            return false;
        }
        $last = Setting::get(self::SETTING);
        if (! is_array($last) || empty($last['at'])) {
            return true;
        }
        $home = ($now ?? now())->copy()->setTimezone(Home::tz());
        if (self::changed($sig, $last['values'] ?? []) !== []) {
            return true;
        }
        if (! $home->isWeekend()) {
            return false;
        }
        $weekendBegan = $home->copy()->startOfDay()->subDays($home->isSunday() ? 1 : 0);

        return \Carbon\Carbon::parse($last['at'])->lt($weekendBegan);
    }

    /** The vitals went out on air: remember what they said, and when. */
    public static function markAired(array $v, ?CarbonInterface $at = null): void
    {
        Setting::put(self::SETTING, ['at' => ($at ?? now())->toIso8601String(), 'values' => self::signature($v)]);
    }
}
