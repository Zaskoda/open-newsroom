<?php

namespace App\Feeds;

use App\Models\Location;
use App\Models\Snapshot;
use App\Support\LunarEclipses;
use App\Support\Moon;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * The sky-and-calendar list for the next ~13 months, in home time:
 *   moon phases, solstices/equinoxes, solar eclipses (US Naval Observatory API),
 *   lunar eclipses (computed, App\Support\LunarEclipses), meteor-shower peaks (yearly table,
 *   with how bright the moon will be), and public holidays in Mexico and the US (Nager.Date).
 */
class SkyCalendar extends Fetcher
{
    /** Typical peak dates (IMO); they move by about a day from year to year. zhr = meteors/hour at best. */
    private const SHOWERS = [
        ['Quadrantids', 1, 3, 110], ['Lyrids', 4, 22, 18], ['Eta Aquariids', 5, 6, 50], ['Southern Delta Aquariids', 7, 30, 25],
        ['Perseids', 8, 12, 100], ['Draconids', 10, 8, 10], ['Orionids', 10, 21, 20], ['Leonids', 11, 17, 15],
        ['Geminids', 12, 14, 150], ['Ursids', 12, 22, 10],
    ];

    public function fetch(): int
    {
        $home = Location::where('is_home', true)->first();
        $tz = $home->timezone ?? 'UTC';
        $from = now($tz)->startOfDay();
        $to = $from->copy()->addMonths(13);
        $events = [];
        $add = function (Carbon $at, string $kind, string $title, ?string $detail = null, bool $timed = true) use (&$events, $tz) {
            $local = $at->copy()->setTimezone($tz);
            $events[] = ['date' => $local->toDateString(), 'time' => $timed ? $local->format('H:i') : null, 'kind' => $kind,
                'title' => $title, 'detail' => $detail, 'at' => $at->toIso8601String()];
        };
        $usno = fn (string $path, array $q) => $this->get("https://aa.usno.navy.mil/api/{$path}", $q)->json();

        // moon phases (next ~13 months)
        try {
            foreach ($usno('moon/phases/date', ['date' => $from->toDateString(), 'nump' => 56])['phasedata'] ?? [] as $p) {
                $at = Carbon::create($p['year'], $p['month'], $p['day'], ...array_map('intval', explode(':', $p['time'])), timezone: 'UTC');
                $add($at, 'moon', $p['phase']);
            }
        } catch (Throwable) {
        }

        foreach ([$from->year, $from->year + 1] as $year) {
            // solstices and equinoxes
            try {
                foreach ($usno('seasons', ['year' => $year])['data'] ?? [] as $s) {
                    if (! in_array($s['phenom'], ['Equinox', 'Solstice'])) {
                        continue;
                    }
                    $at = Carbon::create($s['year'], $s['month'], $s['day'], ...array_map('intval', explode(':', $s['time'])), timezone: 'UTC');
                    $name = $s['phenom'] === 'Equinox' ? ($s['month'] === 3 ? 'March equinox (spring begins)' : 'September equinox (autumn begins)')
                        : ($s['month'] === 6 ? 'June solstice (longest day)' : 'December solstice (shortest day)');
                    $add($at, 'season', $name, 'northern hemisphere');
                }
            } catch (Throwable) {
            }
            // solar eclipses
            try {
                foreach ($usno('eclipses/solar/year', ['year' => $year])['eclipses_in_year'] ?? [] as $e) {
                    $add(Carbon::create($e['year'], $e['month'], $e['day'], 12, timezone: 'UTC'), 'eclipse',
                        preg_replace('/ of \d.*$/', '', $e['event']), 'check where it is visible', false);
                }
            } catch (Throwable) {
            }
            // meteor showers, with the moon's brightness on the peak night
            foreach (self::SHOWERS as [$name, $m, $d, $zhr]) {
                $peak = Carbon::create($year, $m, $d, 3, timezone: $tz);   // best before dawn
                $lit = (int) round(Moon::phase($peak->timestamp)['illumination'] * 100);
                $add($peak, 'meteor', "{$name} meteor shower peak", "up to ~{$zhr}/hour · moon {$lit}% lit"
                    .($lit <= 35 ? ' · good viewing' : ($lit >= 75 ? ' · bright moon washes it out' : '')), false);
            }
            // public holidays
            foreach (['MX' => 'Mexico', 'US' => 'US'] as $cc => $country) {
                try {
                    foreach ($this->get("https://date.nager.at/api/v3/PublicHolidays/{$year}/{$cc}")->json() as $h) {
                        if (($h['global'] ?? true) === false) {
                            continue;   // regional-only
                        }
                        $add(Carbon::parse($h['date'], $tz)->setTime(12, 0), 'holiday', $h['name'],
                            $country.($h['localName'] !== $h['name'] ? " · {$h['localName']}" : ''), false);
                    }
                } catch (Throwable) {
                }
            }
        }

        // lunar eclipses (computed); visible from home if it is night there at maximum
        foreach (LunarEclipses::between($from->timestamp, $to->timestamp) as $e) {
            $at = Carbon::createFromTimestamp($e['at'], 'UTC');
            $h = $at->copy()->setTimezone($tz)->hour;
            $add($at, 'eclipse', ucfirst($e['type']).' lunar eclipse',
                ($h >= 19 || $h < 6) ? 'night-time at home: likely visible' : 'daytime at home: not visible here');
        }

        $events = collect($events)->filter(fn ($e) => $e['date'] >= $from->toDateString() && $e['date'] <= $to->toDateString())
            ->sortBy(fn ($e) => $e['date'].($e['time'] ?? '12:00'))->values()->all();
        Snapshot::put($this->key, 'events', $events);

        return count($events);
    }
}
