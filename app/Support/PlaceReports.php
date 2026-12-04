<?php

namespace App\Support;

use App\Models\Location;
use App\Models\Snapshot;
use App\Services\DashboardData;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * The Rounds (`show = places`; docs/SHOWS-BIBLE.md, "The Rounds"): after each news edition, a visit to Here and each
 * Regular, nearest first, read by an animal native to the place. Three beats a place: now, next, notable. Quiet places
 * in a row are joined into one line. No news (the main programme has that). Written from data: no model, only voices.
 *
 * Two halves:
 *   facts()   reads the data for one place (impure: snapshots, warnings, the place's surroundings)
 *   plan()    turns the places' facts into the running order and its words (pure, tested: tests/Unit/RoundsTest)
 */
class PlaceReports
{
    /** Regulars closer than this to Here are folded into Here's report. */
    public const NEAR_HERE_KM = 50;

    /** At most this many sentences of local news, events and holidays a place (a visit grows by two sentences at most). */
    public const LOCAL_MAX = 2;

    /** The open line's ways (never the same two editions running). {N} places, {K} with something, {W} weekday, {P} part. */
    public const OPENS = [
        'rounds' => 'These are the rounds for {W} {P}. {N} places; {K} {has} something to say.',
        'and' => '{W} {P}, and the rounds. {N} places, {K} with news of their own.',
    ];

    public const OPENS_QUIET = [
        'rounds' => 'These are the rounds for {W} {P}. {N} places, and a quiet {P} at all of them.',
        'and' => '{W} {P}, and the rounds. {N} places, and a quiet {P} at all of them.',
    ];

    /**
     * Here first, then the Regulars as a trip from Here (Support/Trip: nearest neighbour and 2-opt, a region's places
     * together); Regulars next to Here are folded into it.
     */
    public static function places(): array
    {
        $here = Location::where('is_home', true)->where('is_active', true)->first();
        $regs = Location::ordered()->where('layer', 'regular')->get();
        if (! $here) {
            return self::route($regs->values()->all());
        }
        $near = fn ($l) => Geo::km($here->latitude, $here->longitude, $l->latitude, $l->longitude);

        return self::route([$here, ...$regs->reject(fn ($l) => $l->id === $here->id || $near($l) < self::NEAR_HERE_KM)->values()->all()], $here->id);
    }

    /** Locations in trip order from $start (or the first given), the places of one region (country + region) together. */
    public static function route(array $locs, ?int $start = null): array
    {
        $byId = collect($locs)->keyBy('id');
        $pts = array_map(fn ($l) => ['key' => $l->id, 'lat' => $l->latitude, 'lon' => $l->longitude, 'group' => $l->country.'|'.$l->region], $locs);

        return array_map(fn ($p) => $byId[$p['key']], Trip::order($pts, $start));
    }

    /** Regulars folded into Here's report ("the village and the city"). */
    public static function folded(): array
    {
        $here = Location::where('is_home', true)->first();

        return ! $here ? [] : Location::ordered()->where('layer', 'regular')->get()
            ->filter(fn ($l) => Geo::km($here->latitude, $here->longitude, $l->latitude, $l->longitude) < self::NEAR_HERE_KM)->values()->all();
    }

    /** The place's reporter (a person from the cast). */
    public static function hostFor(Location $loc): array
    {
        $people = Cast::people();
        // who reports from where (config engine.place_facts.hosts: animals native to the place); others: a regional match, then a pick
        $host = config('engine.place_facts.hosts', [])[$loc->name] ?? null;
        if ($host && isset($people[$host])) {
            return $people[$host];
        }
        $field = collect($people)->where('slot', 'field')->values();

        return $field[abs(crc32($loc->name)) % max(1, $field->count())];
    }

    // --- the words (pure) ------------------------------------------------------------------------------------------

    /**
     * The running order and its words. $places: facts() of each place, in order. Returns entries:
     *   ['kind' => open|place|quiet|close, 'ids' => [place ids], 'text' => spoken, 'notes' => spoken|null, 'open' => key]
     * A place's 'text' is now + next; 'notes' is its third beat (said as a second line), or null; 'local' what is going on
     * there (news, an event, a holiday: at most LOCAL_MAX sentences from the facts' `happenings`, Support/Happenings),
     * with 'local_items' for the screen, or null; 'conditions' its spots (a place's facts may carry `conditions`:
     * Spots::report for that place), said last, or null.
     */
    public static function plan(array $places, string $weekday, string $part, bool $evening, ?string $lastOpen = null): array
    {
        $out = [];
        $n = count($places);
        // what is going on there (news, an event, a holiday: Support/Happenings), at most two sentences a place; a
        // holiday once per country
        $said = [];
        foreach ($places as &$pl) {
            $pl['local'] ??= ! empty($pl['happenings']) ? Happenings::sentences($pl['happenings'], now($pl['tz'] ?? 'UTC'), self::LOCAL_MAX, $said) : [];
        }
        unset($pl);
        $k = count(array_filter($places, fn ($p) => ! empty($p['notes']) || ! empty($p['local'])));
        $ways = $k ? self::OPENS : self::OPENS_QUIET;
        $keys = array_values(array_diff(array_keys($ways), [$lastOpen])) ?: array_keys($ways);
        $key = $keys[mt_rand(0, count($keys) - 1)];
        $out[] = ['kind' => 'open', 'ids' => array_column($places, 'id'), 'open' => $key, 'notes' => null, 'n' => $n, 'k' => $k,
            'text' => strtr($ways[$key], ['{W}' => $weekday, '{P}' => $part, '{N}' => Say::capWords($n), '{K}' => $k === 0 ? 'none' : Say::words($k),
                '{has}' => $k === 1 ? 'has' : 'have'])];

        // runs of quiet places become one line; a quiet place alone keeps its own two beats
        $prevWarn = null;
        for ($i = 0; $i < $n; $i++) {
            $run = [];
            for ($j = $i; $j < $n && self::quiet($places[$j]) && empty($places[$j]['here']); $j++) {   // Here always has its own report
                $run[] = $places[$j];
            }
            if (count($run) >= 2) {
                $out[] = ['kind' => 'quiet', 'ids' => array_column($run, 'id'), 'text' => self::joined($run), 'notes' => null];
                $i = $j - 1;
                $prevWarn = null;

                continue;
            }
            $p = $places[$i];
            $warn = $p['warnings'][0]['event'] ?? null;
            // the same warning as the place before it: "Boulder shares that advisory. 2 degrees now."
            if ($warn && $warn === $prevWarn && count($p['notes']) === 1 && $p['temp'] !== null) {
                $what = strtolower(preg_replace('/^.*\b(warning|watch|advisory|statement|alert)$/i', '$1', $warn));
                $out[] = ['kind' => 'place', 'ids' => [$p['id']], 'notes' => null, 'shares' => true, 'local' => self::local($p), 'local_items' => array_column($p['local'] ?? [], 'item'),
                    'text' => "{$p['label']} shares that {$what}. ".ucfirst(Say::degrees($p['temp'])).' now.'];
            } else {
                $out[] = ['kind' => 'place', 'ids' => [$p['id']], 'text' => trim(self::now($p).' '.(self::next($p) ?? 'Much the same tomorrow.')),
                    'notes' => $p['notes'] ? implode(' ', array_column(array_slice($p['notes'], 0, 3), 'text')) : null,
                    // what is going on there: the local news, what is coming up, a holiday (Support/Happenings)
                    'local' => self::local($p), 'local_items' => array_column($p['local'] ?? [], 'item'),
                    // its spots (surf, wind, diving, snow: Support/Spots), said after the rest by the same host
                    'conditions' => $p['conditions']['text'] ?? null];
            }
            $prevWarn = $warn;
        }
        $out[] = ['kind' => 'close', 'ids' => [], 'notes' => null, 'text' => 'Those were the rounds.'.($evening ? ' Stay for the long way round.' : '')];

        return $out;
    }

    /**
     * What comes over the travelling map while an entry is said (Support/Stops): ['text' => cues, 'notes' => cues|null].
     * A place: its webcam (or, with none, the reading) with the first beat, the three days with the second, the notable
     * things with the third. A joined line: the list of its places. The open and the close: their card.
     * (The player holds each visit's first and last moments on the map whatever the cues say.)
     */
    public static function cues(array $e, array $p = []): array
    {
        if ($e['kind'] === 'open' || $e['kind'] === 'close') {
            return ['text' => [Stops::cue('card')], 'notes' => null];
        }
        if ($e['kind'] === 'quiet') {
            return ['text' => [Stops::cue('list')], 'notes' => null];
        }
        $first = ! empty($p['cam']) ? 'cam' : ($p['temp'] !== null ? 'now' : 'map');
        if (! empty($e['shares'])) {   // "Boulder shares that advisory. 2 degrees now."
            return ['text' => [Stops::cue('notes'), Stops::cue($first, ucfirst(Say::degrees($p['temp'])).' now.')], 'notes' => null];
        }
        $text = [Stops::cue($first)];
        if (! empty($p['days'])) {
            $text[] = Stops::cue('days', self::next($p) ?? 'Much the same tomorrow.');
        }

        return ['text' => $text, 'notes' => $e['notes'] ? [Stops::cue('notes')] : null];
    }

    /** Beat one: "Lisbon: 27 degrees and humid, a few clouds." Feel-words only when the numbers say so. */
    public static function now(array $p): string
    {
        if ($p['temp'] === null) {
            return "{$p['label']}: no reading just now.";
        }
        $sky = Say::sky($p['code']);
        $feel = self::feel($p);

        return "{$p['label']}: ".Say::degrees($p['temp']).($feel ? " and {$feel}, {$sky}." : " and {$sky}.");
    }

    /** humid (≥ 75% and ≥ 26°), windy (≥ 30 km/h), raw (≤ 5° with wind); fine says nothing. Wind is in knots. */
    public static function feel(array $p): ?string
    {
        $kmh = ($p['wind'] ?? 0) * 1.852;

        return match (true) {
            ($p['temp'] ?? 0) <= 5 && $kmh >= 15 => 'raw',
            $kmh >= 30 => 'windy',
            ($p['humidity'] ?? 0) >= 75 && ($p['temp'] ?? 0) >= 26 => 'humid',
            default => null,
        };
    }

    /** Beat two, only what changes how you'd dress or plan; null when tomorrow is much the same. */
    public static function next(array $p): ?string
    {
        $parts = [];
        $swing = null;
        if (isset($p['today']['max'], $p['tomorrow']['max'])) {
            $d = (int) round($p['tomorrow']['max'] - $p['today']['max']);
            if (abs($d) >= 5) {
                $swing = 'Tomorrow is '.abs($d).' degrees '.($d < 0 ? 'colder' : 'warmer');
            }
        }
        if (! empty($p['wet_by'])) {
            [$what, $when] = $p['wet_by'];
            $parts[] = in_array($when, ['tonight', 'overnight'], true) ? "{$what} {$when}" : "{$what} by {$when}";
        }
        if (! empty($p['frost'])) {
            $parts[] = 'frost tonight';
        }
        if (! $swing && ! $parts) {
            return null;
        }

        return $swing ? $swing.($parts ? ', with '.Say::list($parts) : '').'.' : ucfirst(Say::list($parts)).'.';
    }

    /** Quiet: no third beat, no change in the second, nothing going on there to tell, no conditions at its spots. */
    public static function quiet(array $p): bool
    {
        return empty($p['notes']) && empty($p['local']) && empty($p['conditions']) && self::next($p) === null && $p['temp'] !== null;
    }

    /** A place's local sentences said as one line, or null. */
    private static function local(array $p): ?string
    {
        return ! empty($p['local']) ? implode(' ', array_column($p['local'], 'text')) : null;
    }

    /** "Dallas, Austin and Phoenix: clear, 14 to 19 degrees, nothing to report." */
    public static function joined(array $run): string
    {
        $skies = array_values(array_unique(array_map(fn ($p) => Say::sky($p['code']), $run)));
        if (count($skies) === 2 && (str_contains($skies[0], $skies[1]) || str_contains($skies[1], $skies[0]))) {
            $skies = [strlen($skies[0]) < strlen($skies[1]) ? $skies[0] : $skies[1]];   // "clear" and "mostly clear": clear
        }
        $sky = count($skies) === 1 ? $skies[0] : (count($skies) === 2 ? "{$skies[0]} or {$skies[1]}" : 'mixed skies');
        $t = array_map(fn ($p) => (int) round($p['temp']), $run);
        $temps = min($t) === max($t) ? Say::degrees(min($t))
            : (count($run) === 2 ? Say::temp($t[0]).' and '.Say::degrees($t[1]) : Say::temp(min($t)).' to '.Say::degrees(max($t)));

        return Say::list(array_column($run, 'label')).": {$sky}, {$temps}, nothing to report.";
    }

    // --- the data (impure) -----------------------------------------------------------------------------------------

    /**
     * What one place's report needs: id, name, label (with folded neighbours), temp, code, humidity, wind (kt),
     * today/tomorrow [max, min], wet_by [Rain|Snow, part of day], frost, warnings [[event, until]], notes [[text, item]],
     * plus what the screen shows (current, days, side, clothes, set, tz).
     */
    public static function facts(Location $loc, DashboardData $data, array $folded = []): array
    {
        $tz = $loc->timezone ?: 'UTC';
        $now = now($tz);
        $wx = $data->forecast($loc->id);
        $c = $wx['current'] ?? null;
        $days = collect($wx['daily'] ?? [])->filter(fn ($d) => Carbon::createFromTimestamp($d['t'], $tz)->gte($now->copy()->startOfDay()))->take(3)->values();
        $around = $data->around($loc, false);
        $cam = collect($loc->webcams ?? [])->first();
        $p = [
            'id' => $loc->id, 'name' => $loc->name, 'label' => Say::list(array_merge([$loc->name], array_map(fn ($l) => $l->name, $folded))),
            'lat' => $loc->latitude, 'lon' => $loc->longitude, 'tz' => $tz, 'here' => (bool) $loc->is_home,
            'temp' => $c['temp'] ?? null, 'code' => $c['code'] ?? null, 'humidity' => $c['humidity'] ?? null, 'wind' => $c['wind'] ?? null,
            'today' => $days[0] ?? null, 'tomorrow' => $days[1] ?? null,
            'wet_by' => self::wetBy($wx['hourly'] ?? [], $c, $tz),
            'frost' => isset($days[1]['min']) && $days[1]['min'] <= 0 && ($c['temp'] ?? 0) > 2 && ($days[0]['min'] ?? 1) > 0,
            'current' => $c, 'days' => $days->all(), 'set' => ($around['profile']['sea'] ?? null) ? 'coast' : 'street',
            'side' => ['pin' => [$loc->latitude, $loc->longitude], 'country' => $loc->country ? Gazetteer::byIso($loc->country) : null,
                'cam' => $cam ? ['image' => $cam['image'], 'name' => $cam['name'] ?? null] : null],
            'cam' => $cam ? ['image' => $cam['image'], 'name' => $cam['name'] ?? null] : null,
            'clothes' => Moods::tagsForWeather($c, $days->all()),
        ];
        [$p['warnings'], $p['notes']] = self::notable($loc, $data, $around, $now);
        $p['happenings'] = Happenings::gather($loc, array_map(fn ($l) => $l->id, $folded), $now);

        return $p;
    }

    /** Rain or snow coming in the next 18 hours when it is dry now: ['Rain', 'evening'] or null. */
    public static function wetBy(array $hourly, ?array $c, string $tz): ?array
    {
        if (! $c || ($c['code'] ?? 0) >= 51) {
            return null;
        }
        $now = time();
        foreach ($hourly as $h) {
            if ($h['t'] < $now || $h['t'] > $now + 18 * 3600) {
                continue;
            }
            if (($h['rain'] ?? 0) >= 60 || ($h['code'] ?? 0) >= 51) {
                $snow = in_array((int) ($h['code'] ?? 0), [71, 73, 75, 77, 85, 86], true);

                return [$snow ? 'snow' : 'rain', Say::partOf(Carbon::createFromTimestamp($h['t'], $tz))];
            }
        }

        return null;
    }

    /** Beat three, most serious first, each one sentence: [warnings, notes [[text, item]]]. */
    private static function notable(Location $loc, DashboardData $data, array $around, CarbonInterface $now): array
    {
        $notes = [];
        $warnings = collect($data->warnings($loc->id))->sortByDesc('level')
            ->unique(fn ($w) => $w['event_en'] ?? $w['event'] ?? '')->take(2)->values()
            ->map(fn ($w) => ['event' => $w['event_en'] ?? $w['event'] ?? 'warning', 'until' => ! empty($w['expires']) ? Carbon::parse($w['expires']) : null])->all();
        foreach ($warnings as $w) {
            $notes[] = ['text' => ucfirst(Say::a(strtolower($w['event']))).' is out'.($w['until'] ? ' until '.Say::until($w['until'], $now) : '').'.',
                'item' => 'Warning: '.$w['event']];
        }
        $quake = collect($around['ground'] ?? [])->filter(fn ($e) => $e['kind'] === 'earthquake' && ($e['mag'] ?? 0) >= 4 && $e['at'] > time() - 86400)->sortByDesc('mag')->first();
        if ($quake) {
            $notes[] = ['text' => sprintf('A magnitude %s earthquake struck %d kilometres %s.', Say::num($quake['mag']), $quake['km'], self::dir($quake['dir'], $loc->name)),
                'item' => sprintf('M%.1f quake, %d km %s', $quake['mag'], $quake['km'], $quake['dir'])];
        }
        $aqi = $around['air']['aqi']['v'] ?? null;
        if ($aqi !== null && $aqi > 100) {
            $notes[] = ['text' => 'The air is '.self::air($aqi).': an index of '.round($aqi).'.', 'item' => 'Air quality '.round($aqi)];
        }
        // the sea: rough now (2.5 m+, or well outside its own normal), or a rough-sea watch for later
        $waves = $around['sea']['waves'] ?? null;
        $seaWatch = collect($around['watches'] ?? [])->first(fn ($w) => preg_match('/rough sea|waves/i', $w['title']));
        if ($waves && ($waves['v'] >= 2.5 || ($waves['z'] ?? 0) >= 2.5 && $waves['v'] >= 1.2)) {
            $notes[] = ['text' => 'The sea is rough: waves of '.Say::num($waves['v']).' metres.', 'item' => 'Waves '.Say::num($waves['v']).' m'];
        } elseif ($seaWatch) {
            $notes[] = ['text' => ucfirst(self::spoken($seaWatch['title'], $loc->name)).'.', 'item' => 'Sea: '.$seaWatch['title']];
        }
        $fires = collect($around['nature'] ?? [])->where('kind', 'fire');
        if ($fires->isNotEmpty()) {
            $notes[] = ['text' => $fires->count() === 1 ? sprintf('A wildfire is burning %d kilometres away.', $fires->first()['km'])
                : sprintf('%s wildfires are burning within %d kilometres.', Say::capWords($fires->count()), $fires->max('km')),
                'item' => $fires->count().' fire'.($fires->count() > 1 ? 's' : '').' nearby'];
        }
        // our own watches, but not those repeating an official warning (said) or the sea (above)
        $names = array_column($warnings, 'event');
        foreach (collect($around['watches'] ?? [])->reject(fn ($w) => $w['official'] || preg_match('/rough sea|waves/i', $w['title'])
            || collect($names)->contains(fn ($n) => stripos($w['title'], $n) !== false))->take(1) as $w) {
            $notes[] = ['text' => ucfirst(self::spoken($w['title'], $loc->name)).'.', 'item' => ($w['level'] === 'urgent' ? 'Urgent: ' : 'Watch: ').$w['title']];
        }
        // travel: delays at its airport (FAA, US airports); kept among the three said even when there is more
        if ($a = self::airport($loc, $around['profile']['airport'] ?? null)) {
            $notes = count($notes) >= 3 ? [...array_slice($notes, 0, 2), $a] : [...$notes, $a];
        }

        return [$warnings, array_slice($notes, 0, 3)];
    }

    /**
     * Delays at the place's airport that a traveller feels (FAA status: ground stops, ground delays, arrival and departure
     * delays; closures are notices to pilots): ['text' => spoken, 'item' => screen], or null. US airports only (FAA).
     */
    public static function airport(Location $loc, ?string $code = null): ?array
    {
        $code ??= Profiles::for($loc)['airport'] ?? null;
        if (! $code || ! str_starts_with($code, 'K')) {
            return null;
        }
        $d = collect(Snapshot::get('faa', 'current')?->data['delays'] ?? [])->where('airport', substr($code, 1))
            ->first(fn ($d) => preg_match('/ground stop|ground delay|arrival|departure/i', $d['type']));
        if (! $d) {
            return null;
        }
        $what = match (true) {
            (bool) preg_match('/ground stop/i', $d['type']) => 'flights are being held on the ground',
            (bool) preg_match('/ground delay/i', $d['type']) => 'flights are delayed'.(! empty($d['avg']) ? ' by about '.strtolower($d['avg']) : ''),
            default => 'there are delays'.(! empty($d['max']) ? ' of up to '.strtolower($d['max']) : ''),
        };

        return ['text' => 'At the airport, '.$what.'.', 'item' => 'Airport: '.$d['type'], 'airport' => $code];
    }

    /** US AQI in words. */
    public static function air(float $aqi): string
    {
        return match (true) {
            $aqi > 300 => 'hazardous', $aqi > 200 => 'very unhealthy', $aqi > 150 => 'unhealthy', default => 'unhealthy for sensitive groups',
        };
    }

    /** A watch's title, said aloud: "waves to 4.3 m around Thu 16:00 · Lisbon" → "waves to 4.3 metres around 4 pm on Thursday". */
    public static function spoken(string $t, ?string $place = null): string
    {
        if ($place) {
            $t = preg_replace('/\s*·\s*'.preg_quote($place, '/').'$/u', '', $t);
        }
        $days = ['Mon' => 'Monday', 'Tue' => 'Tuesday', 'Wed' => 'Wednesday', 'Thu' => 'Thursday', 'Fri' => 'Friday', 'Sat' => 'Saturday', 'Sun' => 'Sunday'];
        $t = preg_replace_callback('/\b(Mon|Tue|Wed|Thu|Fri|Sat|Sun) (\d{1,2}):(\d{2})\b/', fn ($m) => Carbon::createFromTime((int) $m[2], (int) $m[3])->format((int) $m[3] ? 'g:i a' : 'g a').' on '.$days[$m[1]], $t);
        $t = preg_replace('/(\d)\s?m\b/u', '$1 metres', $t);
        $t = preg_replace('/(\d)\s?km\b/u', '$1 kilometres', $t);

        return rtrim(preg_replace('/\s*:\s*/', ': ', $t), '. ');
    }

    private static function dir(?string $d, string $place): string
    {
        $words = ['N' => 'north', 'NE' => 'northeast', 'E' => 'east', 'SE' => 'southeast', 'S' => 'south', 'SW' => 'southwest', 'W' => 'west', 'NW' => 'northwest'];

        return isset($words[$d]) ? "{$words[$d]} of {$place}" : 'away';
    }
}
