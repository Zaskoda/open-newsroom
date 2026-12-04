<?php

namespace App\Support;

use App\Models\Location;

/**
 * What matters around each place (its "exposure"): is it on the coast, where its sea is, its nearest
 * buoy and airport, how far to look for quakes and mesh nodes. Stored on locations.profile; a place
 * may override any of it there. Defaults are worked out here.
 */
class Profiles
{
    /** One of the place tables in config engine.place_facts (coastal, sea_point, sports, spot_sea, airport), keyed by name. */
    private static function table(string $name): array
    {
        return (array) config("engine.place_facts.{$name}", []);
    }

    public static function for(Location $loc): array
    {
        $sea = self::table('sea_point')[$loc->name] ?? null;
        $coastal = (bool) (self::table('coastal')[$loc->name] ?? false);
        $spot = self::table('spot_sea')[$loc->name] ?? null;
        $default = [
            'coastal' => $coastal,
            'sea' => $sea ? ['name' => $sea[0], 'lat' => $sea[1], 'lon' => $sea[2]]
                : ($coastal ? ['name' => $loc->name, 'lat' => $loc->latitude, 'lon' => $loc->longitude] : null),
            'airport' => self::table('airport')[$loc->name] ?? null,
            'quake_km' => 500,   // felt-quake range; tsunami exposure uses a wider net for coastal places
            'mesh_km' => in_array($loc->layer, ['here', 'regular'], true) ? 60 : 25,
            'sports' => self::table('sports')[$loc->name] ?? [],
            'spot_sea' => $spot ? ['lat' => $spot[0], 'lon' => $spot[1]] : null,
        ];

        return array_replace($default, $loc->profile ?? []);
    }

    /** Active places known for a sport (any layer), with their profile. */
    public static function spots(): array
    {
        return Location::ordered()->get()->map(fn ($l) => [$l, self::for($l)])->filter(fn ($x) => $x[1]['sports'])->values()->all();
    }

        /** Places that have a sea (shore or sea point), with their profile. */
    public static function withSea(): array
    {
        return Location::watched()->get()->map(fn ($l) => [$l, self::for($l)])->filter(fn ($x) => $x[1]['sea'])->values()->all();
    }
}
