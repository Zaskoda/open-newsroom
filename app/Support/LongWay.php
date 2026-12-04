<?php

namespace App\Support;

use App\Models\Location;
use App\Models\Snapshot;
use App\Services\DashboardData;
use Carbon\Carbon;

/**
 * The Long Way Round (`show = long-way`; docs/SHOWS-BIBLE.md): everywhere else we care about, in five legs, one
 * sentence a place: the one thing most worth knowing there now. Quiet places are bundled at the end of their leg.
 * One voice for the trip (Wanda Lust). Written from data: no model.
 *
 *   facts()   one place's readings (impure)
 *   leg()     which leg a place belongs to; legs(): places by leg, west to east
 *   pick()    the one thing (rules 1–4, in the bible's order)
 *   script()  the whole trip as lines (pure: tests/Unit/LongWayTest)
 *
 * A place's facts: id, name, lat, lon, sports[], temp, code, warning {event, until}|null, snow {fresh, coming, depth, by}|null,
 * surf {height, period, rate}|null, wind {lo, hi, from, tomorrow}|null, dive {calm, water}|null, normal {mean, p10, p90}|null,
 * aqi|null, swing (tomorrow's high minus today's)|null, wet_by [rain|snow, part]|null.
 */
class LongWay
{
    /** The legs' words: the card's opening (four words at most), "First, …", and the region for bundles. */
    public const LEG_WORDS = [
        'mountains' => ['The mountains.', 'the mountains', 'in the mountains', 'nothing new'],
        'coasts' => ['Down to the coasts.', 'the coasts', 'on the coasts', 'nothing unusual'],
        'americas' => ['Across the Americas.', 'the Americas', 'in the Americas', 'nothing unusual'],
        'europe-africa' => ['Over to Europe and Africa.', 'Europe and Africa', 'in Europe and Africa', 'nothing unusual'],
        'asia' => ['And on to Asia.', 'Asia', 'in Asia', 'nothing unusual'],
    ];

    /** Tomorrow "turns" when its high moves this much (degrees) or rain or snow comes. */
    public const SWING = 8;

    /** Between legs, one word, never twice running. */
    public const ONWARD = ['Onward.', 'On.', 'Further.', 'Next leg.'];

    /** The legs in order, key => title (config/shows.php). */
    public static function legNames(): array
    {
        return config('shows.shows.long-way.legs') ?: ['mountains' => 'The Mountains', 'coasts' => 'The Coasts', 'americas' => 'The Americas',
            'europe-africa' => 'Europe and Africa', 'asia' => 'Asia'];
    }

    /** The first leg whose rule the place meets. */
    public static function leg(array $p): string
    {
        $sports = $p['sports'] ?? [];

        return match (true) {
            in_array('snow', $sports, true) => 'mountains',
            (bool) array_intersect(['surf', 'kite', 'windsurf', 'dive'], $sports) => 'coasts',
            $p['lon'] >= -170 && $p['lon'] < -30 => 'americas',
            $p['lon'] >= -30 && $p['lon'] < 60 => 'europe-africa',
            default => 'asia',
        };
    }

    /**
     * key => places, in leg order; inside a leg a trip (Support/Trip) from its westernmost place, the places of one
     * region (a place's `group`: country and region) together. Empty legs left out.
     */
    public static function legs(array $places): array
    {
        $out = array_fill_keys(array_keys(self::legNames()), []);
        foreach ($places as $p) {
            $out[self::leg($p)][] = $p;
        }
        foreach ($out as &$ps) {
            if (count($ps) > 1) {
                usort($ps, fn ($a, $b) => [$a['lon'], $a['id']] <=> [$b['lon'], $b['id']]);
                $byId = array_column($ps, null, 'id');
                $pts = array_map(fn ($p) => ['key' => $p['id'], 'lat' => $p['lat'], 'lon' => $p['lon'], 'group' => $p['group'] ?? null], $ps);
                $ps = array_map(fn ($x) => $byId[$x['key']], Trip::order($pts, $ps[0]['id']));
            }
        }
        unset($ps);

        return array_filter($out);
    }

    /** Is there snow anywhere in the mountains (on the ground or coming)? Summer: the leg is one line. */
    public static function snowy(array $mountains): bool
    {
        foreach ($mountains as $p) {
            if (($p['snow']['fresh'] ?? 0) > 0 || ($p['snow']['coming'] ?? 0) > 0 || ($p['snow']['depth'] ?? 0) > 0.05) {
                return true;
            }
        }

        return false;
    }

    /**
     * The one thing most worth knowing (the bible's picker, first rule that applies):
     *   1 a warning · 2 what the place is known for · 3 unusual heat or cold, poor air · 4 sky and temperature
     * Returns ['rule', 'text', 'quiet', 'headline' => [rank, size, words]|null]. $seen counts first mentions (snow wording).
     */
    public static function pick(array $p, array &$seen = []): array
    {
        $name = $p['name'];
        $t = $p['temp'] !== null ? Say::temp($p['temp']) : null;
        $deg = $p['temp'] !== null ? Say::degrees($p['temp']) : null;

        // 1. an official warning
        if ($w = $p['warning'] ?? null) {
            $what = Say::a(strtolower($w['event']));

            return ['rule' => 1, 'quiet' => false, 'text' => "{$name}: {$what}".(! empty($w['until']) ? " until {$w['until']}" : '').($deg ? "; {$deg}." : '.'),
                'headline' => [1, 0, "{$name}, {$what}"]];
        }
        // 2. what the place is known for, when it is worth saying
        $sports = $p['sports'] ?? [];
        if (in_array('snow', $sports, true) && ($s = $p['snow'] ?? null)) {
            $fresh = (int) round($s['fresh'] ?? 0);
            $coming = (int) round($s['coming'] ?? 0);
            if ($fresh >= 3) {
                $first = empty($seen['fresh']);
                $seen['fresh'] = true;

                return ['rule' => 2, 'quiet' => false, 'text' => "{$name}: {$fresh} centimetres".($first ? ' of new snow' : '').($deg !== null ? ", {$deg}." : '.'),
                    'headline' => [2, $fresh, "{$name}, ".Say::words($fresh).' centimetres of new snow']];
            }
            if ($coming >= 8) {
                $first = empty($seen['coming']);
                $seen['coming'] = true;

                return ['rule' => 2, 'quiet' => false, 'text' => "{$name}: {$coming}".($first ? ' centimetres on the way'.(! empty($s['by']) ? " by {$s['by']}" : '') : ' on the way').'.',
                    'headline' => [5, $coming, "{$name}, ".Say::words($coming).' centimetres of snow on the way']];
            }
        }
        if (array_intersect(['surf'], $sports) && ($s = $p['surf'] ?? null) && in_array($s['rate'], ['fun', 'good', 'big'], true)) {
            $h = Say::num($s['height']);

            return ['rule' => 2, 'quiet' => false, 'text' => "{$name}: a {$h} metre swell".($s['period'] ? ' at '.round($s['period']).' seconds' : '')."; {$s['rate']}.",
                'headline' => $s['rate'] === 'big' ? [3, $s['height'], "{$name}, a {$h} metre swell"] : [6, $s['height'], "{$name}, a {$h} metre swell"]];
        }
        if (array_intersect(['kite', 'windsurf'], $sports) && ($s = $p['wind'] ?? null)) {
            return ['rule' => 2, 'quiet' => false, 'text' => "{$name}: {$s['lo']} to {$s['hi']} knots".(! empty($s['tomorrow']) ? ' tomorrow' : '')." from {$s['from']}.",
                'headline' => [6, $s['hi'], "{$name}, {$s['lo']} to {$s['hi']} knots"]];
        }
        if (in_array('dive', $sports, true) && ($s = $p['dive'] ?? null) && $s['calm'] && $s['water'] !== null) {
            return ['rule' => 2, 'quiet' => false, 'text' => "{$name}: a calm sea, the water ".Say::degrees($s['water']).'.', 'headline' => null];
        }
        // 3. unusual for the place (outside its own normal range by a real margin), or poor air
        if ($p['temp'] !== null && ($n = $p['normal'] ?? null)) {
            $off = (int) round($p['temp'] - $n['mean']);
            if (abs($off) >= 4 && ($p['temp'] > $n['p90'] + 3 || $p['temp'] < $n['p10'] - 3)) {
                return ['rule' => 3, 'quiet' => false, 'text' => "{$name}: {$deg}, ".abs($off).' '.($off > 0 ? 'above' : 'below').' what is normal there.',
                    'headline' => [4, abs($off), "{$name}, ".Say::words(abs($off)).' degrees '.($off > 0 ? 'above' : 'below').' normal']];
            }
        }
        if (($p['aqi'] ?? 0) > 100) {
            $air = PlaceReports::air($p['aqi']);

            return ['rule' => 3, 'quiet' => false, 'text' => "{$name}: ".($t !== null ? "{$t} and ".Say::sky($p['code']).'; ' : '')."the air is {$air}.",
                'headline' => [7, $p['aqi'], "{$name}, the air {$air}"]];
        }
        // 4. sky and temperature, plus tomorrow only if it turns
        if ($t === null) {
            return ['rule' => 4, 'quiet' => true, 'text' => '', 'headline' => null];
        }
        $turn = [];
        if (! empty($p['wet_by'])) {
            [$what, $when] = $p['wet_by'];
            $turn[] = in_array($when, ['tonight', 'overnight'], true) ? "{$what} {$when}" : "{$what} by {$when}";
        }
        if (($p['swing'] ?? null) !== null && abs($p['swing']) >= self::SWING) {
            $turn[] = 'tomorrow '.abs((int) round($p['swing'])).' degrees '.($p['swing'] < 0 ? 'colder' : 'warmer');
        }

        return ['rule' => 4, 'quiet' => ! $turn, 'headline' => null,
            // a place's own sentence says "degrees" (a bare number is for the bundled list: "Lisbon 16, Berlin minus 1")
            'text' => $turn ? "{$name}: {$deg}, ".Say::list($turn).'.' : "{$name}: {$t} and ".Say::sky($p['code']).'.'];
    }

    /**
     * The trip as lines: [['kind' => open|leg|place|bundle|close, 'leg' => key|null, 'text', 'ids' => [place ids]]].
     * Also returns, on the close line, 'count' and 'said' (the places with something to say).
     */
    public static function script(array $places, ?Say $say = null): array
    {
        $say ??= new Say;
        $legs = self::legs($places);
        $n = count($places);
        $lines = [];
        $first = array_key_first($legs);
        $lines[] = ['kind' => 'open', 'leg' => $first, 'ids' => [],
            'text' => 'This is the long way round. '.Say::capWords($n).' '.($n === 1 ? 'place' : 'places').', '.Say::words(count($legs)).' '.(count($legs) === 1 ? 'leg' : 'legs')
                .'.'.($first ? ' First, '.self::LEG_WORDS[$first][1].'.' : '')];
        $said = [];
        $heads = [];
        $seen = [];
        $local = 0;
        $holidays = [];
        foreach ($legs as $key => $ps) {
            [$opening, , $region, $nothing] = self::LEG_WORDS[$key];
            if ($key !== $first) {
                $lines[] = ['kind' => 'leg', 'leg' => $key, 'ids' => [], 'text' => $say->pick(self::ONWARD).' '.$opening];
            }
            if ($key === 'mountains' && ! self::snowy($ps)) {
                $lines[] = ['kind' => 'bundle', 'leg' => $key, 'ids' => array_column($ps, 'id'), 'text' => 'The mountains are bare; nothing to report.'];

                continue;
            }
            $quiet = [];
            $spoken = 0;
            foreach ($ps as $p) {
                $r = self::pick($p, $seen);
                if ($r['quiet']) {
                    if ($r['text'] !== '') {
                        $quiet[] = $p;
                    }

                    continue;
                }
                $spoken++;
                $said[] = $p['name'];
                if ($r['headline']) {
                    $heads[] = $r['headline'];
                }
                // one sentence of what is going on there (news, an event, a holiday), for a place that has its own line,
                // and only so many in the trip (it must not grow long: config places.long_way_max)
                $more = $local < (int) config('engine.places.long_way_max', 10) && ! empty($p['happenings'])
                    ? Happenings::sentences($p['happenings'], now($p['tz'] ?? 'UTC'), 1, $holidays) : [];
                $local += count($more);
                $lines[] = ['kind' => 'place', 'leg' => $key, 'ids' => [$p['id']], 'text' => trim($r['text'].' '.($more[0]['text'] ?? '')),
                    'items' => array_column($more, 'item'), 'local' => $more[0]['text'] ?? null];
            }
            if ($quiet) {
                $list = implode(', ', array_map(fn ($p) => $p['name'].' '.Say::temp($p['temp']), $quiet));
                $lines[] = ['kind' => 'bundle', 'leg' => $key, 'ids' => array_column($quiet, 'id'),
                    'text' => ($spoken ? "Elsewhere {$region}" : ucfirst($region)).", {$nothing}: {$list}."];
            }
        }
        $k = count($said);
        $close = Say::capWords($n).' '.($n === 1 ? 'place' : 'places').', '.($k === 0 ? 'all of them quiet.' : Say::words($k).' with something to say.');
        if ($heads) {
            usort($heads, fn ($a, $b) => [$a[0], -$a[1]] <=> [$b[0], -$b[1]]);   // the rank, then the biggest
            $close .= ' The headline of the trip: '.$heads[0][2].'.';
        }
        $lines[] = ['kind' => 'close', 'leg' => null, 'ids' => [], 'text' => $close.' That was the long way round.', 'said' => $said, 'count' => $k];

        return $lines;
    }

    /**
     * What comes over the travelling map while a line is said (Support/Stops): a place's webcam, or its reading when it
     * has none, then its news or coming event when the line says one; a bundle's list of places; the open, a leg and the
     * close their card.
     */
    public static function cues(array $line, array $p = []): array
    {
        return match ($line['kind']) {
            'place' => [Stops::cue(! empty($p['cam']) ? 'cam' : (($p['temp'] ?? null) !== null ? 'now' : 'map')),
                ...(! empty($line['local']) ? [Stops::cue('notes', $line['local'])] : [])],   // its news or event over the map as it is said
            'bundle' => [Stops::cue('list')],
            default => [Stops::cue('card')],
        };
    }

    // --- the data (impure) -----------------------------------------------------------------------------------------

    public static function facts(Location $loc, DashboardData $data): array
    {
        $tz = $loc->timezone ?: 'UTC';
        $now = now($tz);
        $wx = $data->forecast($loc->id);
        $c = $wx['current'] ?? null;
        $days = collect($wx['daily'] ?? [])->filter(fn ($d) => Carbon::createFromTimestamp($d['t'], $tz)->gte($now->copy()->startOfDay()))->values();
        $profile = Profiles::for($loc);
        $spot = Snapshot::get('spots', 'loc_'.$loc->id)?->data;
        $spot = $spot && ($spot['at'] ?? 0) > time() - 6 * 3600 ? $spot : null;
        $w = collect($data->warnings($loc->id))->sortByDesc('level')->first();
        $base = ($c && ($b = Series::baseline('temperature', $loc->id, (int) now()->format('G')))) && $b->n >= 48 ? $b : null;
        $aqi = Series::latest('us_aqi', $loc->id);
        $wind = $spot && array_intersect(['kite', 'windsurf'], $profile['sports']) ? Spots::wind($spot) : null;
        $cam = collect($loc->webcams ?? [])->first();

        return [
            'id' => $loc->id, 'name' => $loc->name, 'lat' => $loc->latitude, 'lon' => $loc->longitude, 'tz' => $tz, 'sports' => $profile['sports'],
            'temp' => $c['temp'] ?? null, 'code' => $c['code'] ?? null,
            'warning' => $w ? ['event' => $w['event_en'] ?? $w['event'], 'until' => ! empty($w['expires']) ? Say::until(Carbon::parse($w['expires']), $now) : null] : null,
            'snow' => $spot && isset($spot['snow']) ? ['fresh' => (float) ($spot['snow']['past24'] ?? 0), 'coming' => (float) ($spot['snow']['next72'] ?? 0),
                'depth' => (float) ($spot['snow']['depth'] ?? 0), 'by' => $now->copy()->addDays(3)->format('l')] : null,
            'surf' => $spot && in_array('surf', $profile['sports'], true) ? Spots::surf($spot) : null,
            'wind' => $wind && $wind['good'] ? ['lo' => $wind['lo'], 'hi' => $wind['hi'], 'from' => self::hour($wind['from']), 'tomorrow' => $wind['tomorrow']] : null,
            'dive' => $spot && in_array('dive', $profile['sports'], true) ? Spots::dive($spot) : null,
            'normal' => $base ? ['mean' => $base->mean, 'p10' => $base->p10, 'p90' => $base->p90] : null,
            'aqi' => $aqi && $aqi->observed_at->gt(now()->subHours(6)) ? $aqi->value : null,
            'swing' => isset($days[0]['max'], $days[1]['max']) ? $days[1]['max'] - $days[0]['max'] : null,
            'wet_by' => PlaceReports::wetBy($wx['hourly'] ?? [], $c, $tz),
            'cam' => $cam ? ['image' => $cam['image'], 'name' => $cam['name'] ?? null] : null,
            'group' => $loc->country.'|'.$loc->region,
            'happenings' => Happenings::gather($loc, [], $now),
        ];
    }

    private static function hour(Carbon $t): string
    {
        return $t->format('H') === '12' && ! $t->minute ? 'noon' : $t->format('g a');
    }
}
