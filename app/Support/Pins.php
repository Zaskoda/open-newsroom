<?php

namespace App\Support;

use App\Models\Location;
use App\Models\Story;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Pins for a story's map: the specific places it mentions, on top of the countries it shades (the owner: "a story about the
 * gulf of mexico and a flight from Mexico to the US … put a pin in the gulf"). Seas, straits and regions come from a
 * list here (and are found in the story's own words too); towns, cities and islands from our own places, then
 * Open-Meteo's geocoder, kept only when the result lies in one of the story's countries (story places are noisy: a
 * band, a company, "air-defence surveillance station"). Country names are skipped: the map shades them already.
 *
 *   Pins::for($story, $text)  [['name' => …, 'lat' => …, 'lon' => …], …] (at most three)
 */
class Pins
{
    /** Waters and regions with no town to geocode: name => [lat, lon]. */
    public const WATERS = [
        'Gulf of Mexico' => [25.5, -90.5], 'Caribbean Sea' => [15.0, -75.0], 'Gulf of California' => [27.5, -111.0], 'Sea of Cortez' => [27.5, -111.0],
        'Red Sea' => [20.0, 38.5], 'Persian Gulf' => [26.8, 51.5], 'Arabian Gulf' => [26.8, 51.5], 'Gulf of Oman' => [24.5, 58.5],
        'Strait of Hormuz' => [26.6, 56.3], 'Bab el-Mandeb' => [12.6, 43.4], 'Bab al-Mandab' => [12.6, 43.4], 'Gulf of Aden' => [12.5, 47.5],
        'Arabian Sea' => [15.0, 64.0], 'Bay of Bengal' => [15.0, 88.0], 'Strait of Malacca' => [3.0, 100.5], 'South China Sea' => [13.0, 114.0],
        'East China Sea' => [29.0, 125.0], 'Taiwan Strait' => [24.0, 119.5], 'Sea of Japan' => [40.0, 135.0], 'Yellow Sea' => [36.0, 123.0],
        'Black Sea' => [43.2, 34.5], 'Sea of Azov' => [46.0, 36.5], 'Kerch Strait' => [45.3, 36.5], 'Baltic Sea' => [57.5, 19.5],
        'North Sea' => [56.0, 3.0], 'English Channel' => [50.2, -1.5], 'Mediterranean' => [35.5, 18.0], 'Aegean Sea' => [38.5, 25.0],
        'Adriatic Sea' => [43.0, 15.5], 'Gulf of Guinea' => [2.0, 3.0], 'Suez Canal' => [30.5, 32.35], 'Panama Canal' => [9.1, -79.7],
        'Bering Strait' => [65.8, -168.8], 'Barents Sea' => [74.0, 40.0], 'Gulf of Finland' => [59.8, 26.0], 'Bosphorus' => [41.1, 29.05],
        'Gaza Strip' => [31.42, 34.37], 'West Bank' => [31.95, 35.25], 'Golan Heights' => [33.0, 35.75], 'Donbas' => [48.2, 38.0],
        'Crimea' => [45.3, 34.4], 'Kashmir' => [34.5, 75.5], 'Sahel' => [15.0, 2.0], 'Darfur' => [13.5, 24.0], 'Amazon rainforest' => [-3.5, -62.0],
        'Yucatán Peninsula' => [19.5, -88.5], 'Yucatan Peninsula' => [19.5, -88.5], 'Rio Grande' => [29.5, -102.0], 'Atacama' => [-24.0, -69.5],
        'Patagonia' => [-46.0, -70.0], 'Sinai' => [29.5, 33.8], 'Horn of Africa' => [8.0, 46.0], 'Strait of Gibraltar' => [35.95, -5.6],
    ];

    /** Not places to pin: continents, blocs, vague regions, and things that are not places at all. */
    private const SKIP = ['europe', 'asia', 'africa', 'america', 'americas', 'north america', 'south america', 'latin america', 'middle east',
        'southeast asia', 'east asia', 'central asia', 'european union', 'eu', 'nato', 'space', 'the world', 'world', 'oceania', 'antarctica',
        'the west', 'global', 'online', 'internet', 'arctic', 'pacific', 'atlantic', 'pacific ocean', 'atlantic ocean', 'indian ocean'];

    public static function for(Story $s, string $text = ''): array
    {
        $countries = array_map('mb_strtolower', $s->countries ?? []);
        $alias = ['united states of america' => ['united states', 'us', 'usa', 'u.s.'], 'united kingdom' => ['uk', 'britain', 'great britain', 'england'],
            'dominican rep.' => ['dominican republic'], 'czechia' => ['czech republic']];
        $countryNames = $countries;
        foreach ($countries as $c) {
            array_push($countryNames, ...($alias[$c] ?? []));
        }
        $pins = [];
        $add = function (string $name, float $lat, float $lon) use (&$pins) {
            foreach ($pins as $p) {
                if (abs($p['lat'] - $lat) < 0.3 && abs($p['lon'] - $lon) < 0.3) {
                    return;
                }
            }
            $pins[] = ['name' => $name, 'lat' => $lat, 'lon' => $lon];
        };
        // waters and regions, named anywhere in the story
        $hay = mb_strtolower($s->title.' '.implode(' ', $s->places ?? []).' '.$text);
        foreach (self::WATERS as $name => [$lat, $lon]) {
            if (str_contains($hay, mb_strtolower($name))) {
                $add($name, $lat, $lon);
            }
        }
        // the story's places: ours, then the geocoder (in the story's countries only)
        foreach (array_slice($s->places ?? [], 0, 5) as $place) {
            if (count($pins) >= 3) {
                break;
            }
            $key = mb_strtolower(trim($place));
            if ($key === '' || in_array($key, self::SKIP, true) || in_array($key, $countryNames, true) || isset(array_change_key_case(self::WATERS)[$key])) {
                continue;
            }
            if ($loc = Location::where('name', $place)->first()) {
                $add($loc->name, $loc->latitude, $loc->longitude);

                continue;
            }
            if (! $countries) {
                continue;
            }
            if ($g = self::geocode($place, $countryNames)) {
                $add($place, $g[0], $g[1]);
            }
        }

        return array_slice($pins, 0, 3);
    }

    /** A town, city, region or island in one of the story's countries, or null. Remembered (misses too) for a month. */
    private static function geocode(string $place, array $countryNames): ?array
    {
        // "San Juan, Puerto Rico": look up "San Juan", and it must be in Puerto Rico
        $name = trim(preg_replace('/,.*$/', '', $place));
        $within = str_contains($place, ',') ? mb_strtolower(trim(substr($place, strrpos($place, ',') + 1))) : null;
        $k = 'pin2:'.md5(mb_strtolower($place).'|'.implode(',', $countryNames));

        return Cache::remember($k, now()->addDays(30), function () use ($name, $countryNames, $within) {   // false: a miss, remembered
            try {
                $rows = Http::withOptions(['force_ip_resolve' => 'v4'])->timeout(8)->get('https://geocoding-api.open-meteo.com/v1/search',
                    ['name' => $name, 'count' => 6, 'language' => 'en', 'format' => 'json'])->json('results') ?? [];
            } catch (Throwable) {
                return false;
            }
            // a state or capital first, then a sizeable town (15,000+), an island or a port; never a namesake village
            $rank = function ($r) {
                $f = $r['feature_code'] ?? '';
                $pop = $r['population'] ?? 0;

                return match (true) {
                    in_array($f, ['ADM1', 'PPLC'], true) => 4,
                    str_starts_with($f, 'PPLA') && $pop >= 15000 => 3,
                    in_array($f, ['ISL', 'ISLS', 'PEN', 'PRT', 'AIRP'], true) => 2,
                    str_starts_with($f, 'PPL') && $pop >= 15000 => 1,
                    default => 0,
                };
            };
            $ok = collect($rows)->filter(function ($r) use ($countryNames, $within, $rank) {
                $country = mb_strtolower($r['country'] ?? '');
                $where = $within === null || in_array($within, [$country, mb_strtolower($r['admin1'] ?? '')], true);

                return $where && ($within !== null || in_array($country, $countryNames, true)) && $rank($r) > 0;
            })->sortByDesc(fn ($r) => [$rank($r), $r['population'] ?? 0])->first();

            return $ok ? [(float) $ok['latitude'], (float) $ok['longitude']] : false;
        }) ?: null;
    }
}
