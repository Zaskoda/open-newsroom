<?php

namespace App\Support;

use App\Models\Snapshot;

/**
 * The tropical systems the National Hurricane Center has active now (Feeds\NhcStorms' `active` snapshot), every
 * strength: depressions and tropical storms too, which no finding speaks of (the Sea analyst starts at hurricanes).
 * One shape for Discord's `hazards` and the Broadcast's weather.
 */
class Tropics
{
    /** NHC classification codes in words. */
    public const CLASSES = ['TD' => 'Tropical Depression', 'TS' => 'Tropical Storm', 'HU' => 'Hurricane', 'MH' => 'Major Hurricane',
        'STD' => 'Subtropical Depression', 'STS' => 'Subtropical Storm', 'PTC' => 'Potential Tropical Cyclone', 'PC' => 'Post-tropical Cyclone',
        'TY' => 'Typhoon', 'STY' => 'Super Typhoon', 'TC' => 'Tropical Cyclone'];

    /**
     * Each active system, strongest first: name, class (in words), kt, kmh, pressure (mb), dir (compass), deg, mph and
     * kmh_move (its motion), lat, lon.
     */
    public static function active(): array
    {
        return collect(Snapshot::get('nhc_storms', 'active')?->data ?? [])->filter(fn ($s) => is_array($s) && ($s['name'] ?? '') !== '')
            ->map(function ($s) {
                $kt = (int) ($s['intensity'] ?? 0);
                $class = strtoupper((string) ($s['classification'] ?? ''));
                $deg = is_numeric($s['movementDir'] ?? null) ? (int) $s['movementDir'] : null;
                $mph = is_numeric($s['movementSpeed'] ?? null) ? (int) $s['movementSpeed'] : null;
                // a hurricane of 96 kt or more is a major hurricane, whatever the code says
                $word = $class === 'HU' && $kt >= 96 ? 'Major Hurricane' : (self::CLASSES[$class] ?? ($class !== '' ? $class : 'Tropical system'));

                return ['name' => (string) $s['name'], 'class' => $word, 'kt' => $kt, 'kmh' => (int) round($kt * 1.852),
                    'pressure' => is_numeric($s['pressure'] ?? null) ? (int) $s['pressure'] : null,
                    'deg' => $deg, 'dir' => $deg === null ? null : self::compass($deg), 'mph' => $mph, 'kmh_move' => $mph === null ? null : (int) round($mph * 1.609),
                    'lat' => $s['latitudeNumeric'] ?? null, 'lon' => $s['longitudeNumeric'] ?? null];
            })->sortByDesc('kt')->values()->all();
    }

    /** A bearing as a compass word: 315 → "north-west". */
    public static function compass(int $deg): string
    {
        $dirs = ['north', 'north-north-east', 'north-east', 'east-north-east', 'east', 'east-south-east', 'south-east', 'south-south-east',
            'south', 'south-south-west', 'south-west', 'west-south-west', 'west', 'west-north-west', 'north-west', 'north-north-west'];

        return $dirs[(int) round((($deg % 360) + 360) % 360 / 22.5) % 16];
    }
}
