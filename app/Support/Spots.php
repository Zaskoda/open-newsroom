<?php

namespace App\Support;

use App\Models\Snapshot;
use Illuminate\Support\Carbon;

/**
 * Conditions at the spots (Feeds/SpotConditions), as the broadcast says them: one sport at a time, each named once,
 * only what is worth saying (a good swell, a kiteable afternoon, fresh snow, a calm sea for diving), quiet spots in a
 * few words or not at all. The places known for a sport (config engine.place_facts.sports): wind, surf, diving,
 * the mountains (snow). Not team sports: those stay out of the newsroom.
 *
 *   Spots::report()  ['text' => spoken, 'items' => [screen lines], 'pins' => [[name, lat, lon]]] or null
 *
 * Said in The Rounds since 2026-11-30 (the owner: "that belongs somewhere else, maybe just in the places segment"), not in
 * the news's weather: each place's own spots after its report (`report([$id, …])`), the rest in one short part of
 * their own (`report(null, [ids already said])`).
 */
class Spots
{
    /** Kiteable and windsurfable: knots, and the gust above which it's too much. */
    private const WIND = [12, 30, 34];

    public static function all(): array
    {
        return Snapshot::where('source_key', 'spots')->get()->map(fn ($s) => $s->data)
            ->filter(fn ($d) => ($d['at'] ?? 0) > time() - 6 * 3600)->values()->all();
    }

    /**
     * @param  int[]|null  $only    only the spots at these places (location ids); null: every spot
     * @param  int[]  $except  not the spots at these places
     * @param  string  $lead  the words before the report ('' for a place's own spots, said by its host)
     */
    public static function report(?array $only = null, array $except = [], string $lead = 'Now, conditions at the spots. '): ?array
    {
        $spots = array_values(array_filter(self::all(), fn ($s) => ($only === null || in_array((int) ($s['id'] ?? 0), $only, true))
            && ! in_array((int) ($s['id'] ?? 0), $except, true)));
        if (! $spots) {
            return null;
        }
        $by = fn (string $sport) => array_values(array_filter($spots, fn ($s) => in_array($sport, $s['sports'] ?? [], true)));
        $parts = [];
        $items = [];
        $pins = [];
        $pin = function ($s) use (&$pins) {
            $pins[$s['name']] = ['name' => $s['name'], 'lat' => $s['lat'], 'lon' => $s['lon']];
        };

        // surf: swell height and period at each surf spot
        $surf = [];
        foreach ($by('surf') as $s) {
            $r = self::surf($s);
            if ($r) {
                $surf[] = $r;
                $items[] = "{$s['name']} · surf · {$r['short']}";
                $pin($s);
            }
        }
        if ($surf) {
            usort($surf, fn ($a, $b) => $b['height'] <=> $a['height']);   // the best swell first
            $parts[] = 'For surfers: '.self::list(array_column($surf, 'said')).'.';
        }

        // wind: kiting and windsurfing, today's window
        $wind = [];
        foreach (array_merge($by('kite'), $by('windsurf')) as $s) {
            if (isset($wind[$s['name']])) {
                continue;
            }
            $r = self::wind($s);
            $wind[$s['name']] = $r;
            $items[] = "{$s['name']} · wind · {$r['short']}";
            $pin($s);
        }
        if ($wind) {
            $good = array_filter($wind, fn ($r) => $r['good']);
            $calm = array_keys(array_filter($wind, fn ($r) => ! $r['good']));
            $said = array_column($good, 'said');
            if ($calm) {
                $said[] = self::list($calm).(count($calm) > 1 ? ' stay too light' : ' stays too light');
            }
            $parts[] = 'On the water for kiters and windsurfers: '.self::list($said).'.';
        }

        // diving: a calm sea and its temperature
        foreach ($by('dive') as $s) {
            if ($r = self::dive($s)) {
                $parts[] = 'Under the water: '.$r['said'].'.';
                $items[] = "{$s['name']} · diving · {$r['short']}";
                $pin($s);
            }
        }

        // snow: fresh snow first, then what's coming; summer (no snow anywhere) says nothing
        $snow = collect($by('snow'))->map(fn ($s) => $s + ['fresh' => (float) ($s['snow']['past24'] ?? 0), 'coming' => (float) ($s['snow']['next72'] ?? 0),
            'deep' => (float) ($s['snow']['depth'] ?? 0)]);
        if ($snow->contains(fn ($s) => $s['fresh'] > 0 || $s['coming'] > 0 || $s['deep'] > 0.05)) {
            $fresh = $snow->filter(fn ($s) => $s['fresh'] >= 3)->sortByDesc('fresh')->take(3)->values();
            $coming = $snow->filter(fn ($s) => $s['coming'] >= 8)->reject(fn ($s) => $fresh->contains('name', $s['name']))->sortByDesc('coming')->take(2)->values();
            $said = [];
            foreach ($fresh as $k => $s) {
                $said[] = $k === 0 ? self::cm($s['fresh']).' of new snow at '.$s['name'] : self::cm($s['fresh'], false).' at '.$s['name'];
                $items[] = "{$s['name']} · snow · ".self::cm($s['fresh'], true).' new';
                $pin($s);
            }
            foreach ($coming as $k => $s) {
                $said[] = ($k === 0 ? ($fresh->isEmpty() ? '' : 'with ').self::cm($s['coming']).' more on the way at ' : self::cm($s['coming'], false).' at ').$s['name']
                    .($k === count($coming) - 1 ? ' over the next three days' : '');
                $items[] = "{$s['name']} · snow · ".self::cm($s['coming'], true).' coming';
                $pin($s);
            }
            $parts[] = $said ? 'On the mountains, '.self::list($said).'.' : 'On the mountains, no new snow in the last day, and none much on the way.';
        }

        if (! $parts) {
            return null;
        }

        return ['text' => $lead.implode(' ', $parts), 'items' => array_slice($items, 0, 8), 'pins' => array_values($pins),
            'ids' => array_values(array_unique(array_map(fn ($s) => (int) ($s['id'] ?? 0), $spots)))];
    }

    /** Surf: the swell now (and its period) rated small, fun, good or big; a strong wind spoils it. */
    public static function surf(array $s): ?array
    {
        $c = $s['sea'] ?? null;
        $h = $c['swell_wave_height'] ?? $c['wave_height'] ?? null;
        $p = $c['swell_wave_period'] ?? null;
        if ($h === null) {
            return null;
        }
        $kt = collect($s['wind'] ?? [])->take(6)->avg('kt');
        $m = rtrim(rtrim(number_format($h, 1), '0'), '.');
        $period = $p ? ' at '.round($p).' seconds' : '';
        $rate = match (true) {
            $h < 0.4 => 'flat',
            $h >= 2.5 => 'big',
            $h >= 1.0 && ($p ?? 0) >= 10 => 'good',
            $h >= 0.7 && ($p ?? 0) >= 8 => 'fun',
            default => 'small',
        };
        if ($rate === 'flat') {
            return ['said' => "{$s['name']} is flat", 'short' => 'flat', 'height' => $h, 'rate' => 'flat', 'period' => $p];
        }
        $windy = $kt !== null && $kt > 15 ? ', but windy' : '';

        return ['height' => $h, 'rate' => $rate, 'period' => $p, 'windy' => (bool) $windy, 'said' => "{$s['name']} has a {$m} metre swell{$period}, {$rate}{$windy}", 'short' => "{$m} m".($p ? ' @ '.round($p).' s' : '')." · {$rate}{$windy}"];
    }

    /** Wind today (in daylight): the hours between 12 and 30 knots with gusts under 34, as a window. */
    public static function wind(array $s): array
    {
        $tz = $s['tz'] ?? 'UTC';
        $day = collect($s['wind'] ?? [])->filter(function ($x) use ($tz) {
            $h = (int) Carbon::createFromTimestamp($x['t'], $tz)->format('G');

            return $h >= 8 && $h <= 18 && Carbon::createFromTimestamp($x['t'], $tz)->isSameDay(Carbon::now($tz));
        });
        if ($day->isEmpty()) {   // late in the day: tomorrow's
            $day = collect($s['wind'] ?? [])->filter(fn ($x) => ($h = (int) Carbon::createFromTimestamp($x['t'], $tz)->format('G')) >= 8 && $h <= 18)->take(11);
        }
        $ok = $day->filter(fn ($x) => $x['kt'] >= self::WIND[0] && $x['kt'] <= self::WIND[1] && ($x['gust'] ?? 0) <= self::WIND[2])->values();
        $max = round($day->max('kt') ?? 0);
        if ($ok->count() < 2) {
            return ['good' => false, 'said' => '', 'short' => "light, up to {$max} kt", 'max' => $max];
        }
        $from = Carbon::createFromTimestamp($ok->first()['t'], $tz);
        $to = Carbon::createFromTimestamp($ok->last()['t'], $tz)->addHour();
        $lo = round($ok->min('kt'));
        $hi = round($ok->max('kt'));
        $when = $from->isSameDay(Carbon::now($tz)) ? '' : ' tomorrow';

        return ['good' => true, 'lo' => $lo, 'hi' => $hi, 'from' => $from, 'to' => $to, 'tomorrow' => $when !== '', 'said' => "{$s['name']} gets {$lo} to {$hi} knots{$when} from about ".self::hour($from).' to '.self::hour($to),
            'short' => "{$lo}–{$hi} kt, ".$from->format('ga').'–'.$to->format('ga')];
    }

    /** Diving: the sea calm enough (waves under a metre) and its temperature. */
    public static function dive(array $s): ?array
    {
        $c = $s['sea'] ?? null;
        if (! $c || ! isset($c['wave_height'])) {
            return null;
        }
        $w = $c['wave_height'];
        $t = isset($c['sea_surface_temperature']) ? round($c['sea_surface_temperature']).' degrees' : null;
        $calm = $w < 0.8;

        return ['calm' => $calm, 'water' => isset($c['sea_surface_temperature']) ? round($c['sea_surface_temperature']) : null, 'said' => "{$s['name']}'s sea is ".($calm ? 'calm' : 'choppy, '.rtrim(rtrim(number_format($w, 1), '0'), '.').' metre waves').($t ? ", the water {$t}" : ''),
            'short' => ($calm ? 'calm' : 'choppy').($t ? " · {$t}" : '')];
    }

    private static function cm(float $cm, bool $unit = true): string
    {
        $n = (int) round($cm);

        return $unit ? "{$n} centimetre".($n === 1 ? '' : 's') : (string) $n;
    }

    private static function hour(Carbon $t): string
    {
        return $t->format('g').' '.($t->format('A') === 'AM' ? 'a.m.' : 'p.m.');
    }

    private static function list(array $parts): string
    {
        $parts = array_values(array_filter($parts, fn ($p) => $p !== ''));

        return count($parts) > 1 ? implode(', ', array_slice($parts, 0, -1)).' and '.end($parts) : ($parts[0] ?? '');
    }
}
