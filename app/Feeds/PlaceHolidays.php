<?php

namespace App\Feeds;

use App\Models\Location;
use App\Models\Snapshot;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Public holidays in each place's own country (Nager.Date, free, no key), so a place's report can say "Thursday is
 * Thanksgiving Day" or "Saturday is Revolution Day". SkyCalendar already reads Mexico and the US for the home calendar
 * (in home time, national only); this covers every country we have a place in, cached per country and year as
 * `Snapshot(place_holidays, "{CC}-{year}")` and fetched again only when a week old: about two requests per country a
 * week. A country Nager.Date does not cover (204/404) is remembered as empty.
 */
class PlaceHolidays extends Fetcher
{
    public function fetch(): int
    {
        $countries = Location::where('is_active', true)->whereNotNull('country')->pluck('country')->map(fn ($c) => strtoupper($c))->unique()->values();
        $n = 0;
        $errors = [];
        $tried = 0;
        foreach ($countries as $cc) {
            foreach ([now()->year, now()->year + 1] as $y) {
                $snap = Snapshot::get($this->key, "{$cc}-{$y}");
                if ($snap && $snap->fetched_at?->gt(now()->subDays((int) config('engine.places.holidays.every_days', 7)))) {
                    continue;
                }
                $tried++;
                try {
                    $res = $this->http()->get("https://date.nager.at/api/v3/PublicHolidays/{$y}/{$cc}");
                    $rows = $res->successful() ? ($res->json() ?? []) : ($res->status() === 404 || $res->status() === 204 ? [] : $res->throw());
                    Snapshot::put($this->key, "{$cc}-{$y}", array_map(fn ($h) => ['date' => $h['date'], 'name' => $h['name'], 'localName' => $h['localName'] ?? null,
                        'global' => $h['global'] ?? true, 'counties' => $h['counties'] ?? null], is_array($rows) ? $rows : []));
                    $n++;
                } catch (Throwable $e) {
                    $errors[] = "{$cc} {$y}: ".Str::limit($e->getMessage(), 100);
                }
            }
        }
        if ($errors && count($errors) === $tried) {
            throw new RuntimeException(implode('; ', array_slice($errors, 0, 5)));
        }

        return $n;
    }
}
