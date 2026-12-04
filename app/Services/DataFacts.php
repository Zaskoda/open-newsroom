<?php

namespace App\Services;

use App\Models\Advice;
use App\Models\Event;
use App\Models\Headline;
use App\Models\Location;
use App\Models\Story;
use App\Models\StoryEvent;
use App\Models\StoryFact;
use App\Models\StoryItem;
use App\Support\Gazetteer;
use App\Support\Geo;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * DATA AS FACTS: measurements (the `events` table) joined to the news (stories), by code only, no model.
 *
 * Why: a magnitude 5.0 under Los Angeles was stored as severity 1 of 3 although thousands felt it; a 7.4 in the Bering Sea
 * sat in `events` 90 minutes before the first headline; a 6.7 in Kamchatka never reached a story at all. So:
 *
 *  1. significance() scores an event by EXPOSURE, not size alone (people who felt it, USGS's PAGER, tsunami flag, depth,
 *     distance to the owner's places). collapse() keeps one row per physical event (USGS lists some quakes twice), and an
 *     aftershock is no event of its own: it only counts in its mainshock's facts (significant()).
 *  2. A significant event is matched to the live story about it (kind words, place, magnitude, time) and its measurement
 *     is written into `story_facts` as tier `data`: short, plain sentences built from the record. A revised measurement
 *     replaces the earlier facts of that event (`story_facts.event_id`) instead of piling up beside them.
 *  3. A significant event no story is about after a grace period starts a story itself, its text written by code
 *     (`model = 'data'`). When the news later forms its own story, the data story is folded into it (Stories::merge).
 *
 * Advisory mode (`engine.data_facts.mode = advise`, the default): everything is worked out but nothing is changed;
 * each step is recorded in `advice` for review. In `act` mode it is done and recorded as done.
 */
class DataFacts
{
    public const PIECE = 'data_facts';

    /**
     * THE SIGNIFICANCE RULES, all in one place. Points add up; 3 attaches an event to its story, 4 may start one
     * (config engine.data_facts). Worked examples: a 5.0 under Los Angeles felt by 500 people = 1 + 2.7 + 0.5 = 4.2;
     * a 6.0 in mid-ocean felt by nobody = 2 + 0.5 = 2.5; a 7.4 in the Bering Sea, tsunami flag, felt by 30 = 3.4 + 1.5 + 1 + 0.5 = 6.4;
     * a 3.5 aftershock felt by 768 = 0 + 0 (capped) + 0.5 = 0.5, not 3.4: felt reports lift a quake only as far as its size allows.
     */
    public const RULES = [
        'quake_from' => 4.0,     // size: magnitude − 4 (M5 = 1, M6 = 2, M7 = 3); below M4 nothing
        'felt' => 1.0,           // × log10(1 + people who told USGS they felt it): 10 people = 1, 100 = 2, 1000 = 3
        'felt_cap' => [3.5, 2.0],   // ...but at most 2 × (magnitude − 3.5): M4 ≤ 1, M4.5 ≤ 2, M5 ≤ 3 (a city feels every small quake)
        'pager' => ['yellow' => 2.0, 'orange' => 3.0, 'red' => 4.0],   // USGS PAGER: damage and deaths expected (green = 0)
        'tsunami' => 1.0,        // USGS's tsunami flag, from config tsunami_from (6.5): USGS sets it liberally, even for a 3.7 on the coast
        'shallow' => [70, 0.5],  // shallower than 70 km: shakes the surface harder
        'deep' => [300, -1.0],   // deeper than 300 km: felt little
        'near' => ['km' => 500, 'home' => 3.0, 'other' => 1.5],   // near the owner's places: full points on top, none at 500 km
        'gdacs' => ['red' => 5.0, 'orange' => 3.5],   // GDACS alert level (green = 0; droughts never: they last months)
        'other' => 1.0,          // any other kind: severity + 1 from severity 2 (2 → 3, 3 → 4)
    ];

    /**
     * THE MATCH RULES (is a story about this event?), all in one place. Points add up; config `min_match` (3) is enough.
     * Before any points: the story must have been seen since the event, and one of its headlines that uses a word for
     * the kind of thing must be published from 2 h before to 48 h after it (its own evidence; `first_seen_at` is not
     * used: a stray or mis-dated headline makes it hours or days too early). A story whose title and places name another
     * country, or another region of the same country (Alaska is not California), is not about it at all.
     * Worked examples (real, 2026-11-30): the Bering Sea 7.4 and "7.4 Magnitude Earthquake Strikes Alaska Bering Sea" =
     * 0.5 + Attu 2 + Alaska 1 + country beside a place 1 + 7.4 1.5 = 6; the Chiapas 6.8 and "6.8-magnitude earthquake shakes several regions of
     * Mexico" = 0.5 + country 1 + 6.8 1.5 + prompt 0.5 = 3.5; a Hermosa Beach 4.0 and the Alaska story = 0 (another region).
     */
    public const MATCH = [
        'kind' => 0.5,             // a word for the kind of thing (required)
        'place' => 2.0,            // a specific place of the event (a town, an island: Manhattan Beach, Attu)
        'region' => 1.0,           // the event's state or province (California, Alaska, Chiapas)
        'country' => 1.0,          // the country, only beside a specific place or when the event names no region: alone it never matches
        'magnitude' => 1.5,        // a magnitude within 0.2 of the measured one (agencies differ)
        'wrong_magnitude' => -3.0, // the story's title gives magnitudes, none within 0.5: a "7.4" story is not about a 4.0
        'prompt' => 0.5,           // its first headline about it came within 6 hours
    ];

    /** Words a story about each kind of thing uses (lower case; 5+ letters also match as a beginning: quake → quakes). */
    public const KIND_WORDS = [
        'earthquake' => ['earthquake', 'quake', 'tremor', 'temblor', 'seismic', 'aftershock', 'tsunami', 'sismo', 'terremoto'],
        'cyclone' => ['cyclone', 'hurricane', 'typhoon', 'storm', 'tropical'],
        'flood' => ['flood', 'flooding', 'floods', 'inundation', 'deluge', 'landslide'],
        'volcano' => ['volcano', 'volcanic', 'eruption', 'erupt', 'erupts', 'lava', 'ash'],
        'fire' => ['wildfire', 'fire', 'fires', 'blaze', 'bushfire'],
        'drought' => ['drought'],
        'space_alert' => ['solar', 'geomagnetic', 'flare', 'aurora', 'auroras', 'radiation', 'sunspot'],
        'outage' => ['outage', 'outages', 'down', 'disruption', 'offline', 'unavailable'],
        'internet_outage' => ['internet', 'outage', 'blackout', 'shutdown', 'disruption', 'connectivity'],
    ];

    /** GDACS event types as the kind of thing they are (a GDACS earthquake is the same quake USGS measured). */
    private const GDACS_KINDS = ['EQ' => 'earthquake', 'TC' => 'cyclone', 'FL' => 'flood', 'VO' => 'volcano', 'WF' => 'fire', 'DR' => 'drought', 'TS' => 'earthquake'];

    /** The measuring body, as a newsreader names it. */
    private const BODIES = ['usgs_quakes' => 'USGS', 'emsc' => 'EMSC', 'ssn_mexico' => 'SSN Mexico', 'gdacs' => 'GDACS', 'ioda' => 'IODA',
        'swpc_alerts' => 'NOAA SWPC', 'eonet' => 'NASA EONET'];

    /** Duplicates of one physical event: same kind within this many seconds and kilometres. */
    private const SAME_SECONDS = 90;

    private const SAME_KM = 100;

    /** Words in place names that say nothing about where (USGS: "Rat Islands, Aleutian Islands"; EMSC: "NEAR EAST COAST OF"). */
    private const GENERIC = ['near', 'coast', 'east', 'west', 'north', 'south', 'northern', 'southern', 'eastern', 'western', 'central', 'island',
        'islands', 'region', 'ridge', 'ocean', 'offshore', 'border', 'area', 'peninsula', 'gulf', 'off', 'the', 'and', 'of', 'sea', 'rise', 'state',
        'province', 'district', 'city', 'mount', 'flood', 'cyclone', 'drought', 'earthquake', 'alert', 'green', 'orange', 'red', 'magnitude', 'depth',
        'beach', 'station', 'nueva', 'nuevo', 'santa', 'valley', 'river', 'point', 'port', 'fort', 'lake', 'town', 'village', 'bay'];

    /**
     * Regions inside countries, for "same country is not enough": US states (from ABBREVIATIONS), Mexican states, and a
     * few big cities that stand for their state in headlines. Washington and Georgia are left out of what stories are
     * searched for (the capital, the country); an event's own place still names them.
     */
    private const MX_STATES = ['Aguascalientes', 'Baja California Sur', 'Campeche', 'Chiapas', 'Chihuahua', 'Coahuila', 'Colima', 'Durango', 'Guanajuato',
        'Guerrero', 'Hidalgo', 'Jalisco', 'Michoacan', 'Morelos', 'Nayarit', 'Nuevo Leon', 'Oaxaca', 'Puebla', 'Queretaro', 'Quintana Roo', 'San Luis Potosi',
        'Sinaloa', 'Sonora', 'Tabasco', 'Tamaulipas', 'Tlaxcala', 'Veracruz', 'Yucatan', 'Zacatecas'];

    private const CITIES = ['Los Angeles' => 'California', 'San Francisco' => 'California', 'San Diego' => 'California', 'Anchorage' => 'Alaska',
        'Honolulu' => 'Hawaii', 'Las Vegas' => 'Nevada', 'Seattle' => 'Washington'];

    /** USGS writes US states (and Mexico) as abbreviations: "5 km NW of Ridgecrest, CA". */
    private const ABBREVIATIONS = ['AL' => 'Alabama', 'AK' => 'Alaska', 'AZ' => 'Arizona', 'AR' => 'Arkansas', 'CA' => 'California', 'CO' => 'Colorado',
        'CT' => 'Connecticut', 'DE' => 'Delaware', 'FL' => 'Florida', 'GA' => 'Georgia', 'HI' => 'Hawaii', 'ID' => 'Idaho', 'IL' => 'Illinois', 'IN' => 'Indiana',
        'IA' => 'Iowa', 'KS' => 'Kansas', 'KY' => 'Kentucky', 'LA' => 'Louisiana', 'ME' => 'Maine', 'MD' => 'Maryland', 'MA' => 'Massachusetts', 'MI' => 'Michigan',
        'MN' => 'Minnesota', 'MS' => 'Mississippi', 'MO' => 'Missouri', 'MT' => 'Montana', 'NE' => 'Nebraska', 'NV' => 'Nevada', 'NH' => 'New Hampshire',
        'NJ' => 'New Jersey', 'NM' => 'New Mexico', 'NY' => 'New York', 'NC' => 'North Carolina', 'ND' => 'North Dakota', 'OH' => 'Ohio', 'OK' => 'Oklahoma',
        'OR' => 'Oregon', 'PA' => 'Pennsylvania', 'RI' => 'Rhode Island', 'SC' => 'South Carolina', 'SD' => 'South Dakota', 'TN' => 'Tennessee', 'TX' => 'Texas',
        'UT' => 'Utah', 'VT' => 'Vermont', 'VA' => 'Virginia', 'WA' => 'Washington', 'WV' => 'West Virginia', 'WI' => 'Wisconsin', 'WY' => 'Wyoming',
        'MX' => 'Mexico', 'B.C.' => 'Baja California'];

    private const COMPASS = ['N' => 'north', 'NNE' => 'north-northeast', 'NE' => 'northeast', 'ENE' => 'east-northeast', 'E' => 'east', 'ESE' => 'east-southeast',
        'SE' => 'southeast', 'SSE' => 'south-southeast', 'S' => 'south', 'SSW' => 'south-southwest', 'SW' => 'southwest', 'WSW' => 'west-southwest', 'W' => 'west',
        'WNW' => 'west-northwest', 'NW' => 'northwest', 'NNW' => 'north-northwest'];

    private const PAGER = ['green' => 'little damage and few or no casualties are expected', 'yellow' => 'some damage and casualties are possible',
        'orange' => 'significant damage and casualties are likely', 'red' => 'extensive damage and many casualties are probable'];

    private ?Collection $locations = null;

    // --- 1. significance ---------------------------------------------------------------------------------------------

    /** How much an event matters, by exposure (see RULES). 0 = not at all. */
    public function significance(Event $e): float
    {
        $d = $e->data ?? [];
        $r = self::RULES;
        if ($e->kind === 'earthquake') {
            $depth = isset($d['depth_km']) ? (float) $d['depth_km'] : null;
            $mag = (float) $e->magnitude;
            $s = max(0, $mag - $r['quake_from'])
                + min($r['felt'] * log10(1 + max(0, (int) ($d['felt'] ?? 0))), max(0, $r['felt_cap'][1] * ($mag - $r['felt_cap'][0])))
                + ($r['pager'][$d['pager_alert'] ?? ''] ?? 0)
                + ($this->tsunamiFlag($e) ? $r['tsunami'] : 0)
                + ($depth === null ? 0 : ($depth < $r['shallow'][0] ? $r['shallow'][1] : ($depth > $r['deep'][0] ? $r['deep'][1] : 0)));
        } elseif ($e->kind === 'gdacs') {
            $s = ($d['type'] ?? '') === 'DR' ? 0 : ($r['gdacs'][$d['alert_level'] ?? ''] ?? 0);
        } else {
            $s = $e->severity >= 2 ? $e->severity + $r['other'] : 0;
        }

        return round($s > 0 ? $s + $this->nearUs($e) : 0, 2);
    }

    /** USGS's tsunami flag, counted (and told) only for a quake large enough that the flag means something. */
    private function tsunamiFlag(Event $e): bool
    {
        return ! empty($e->data['tsunami']) && (float) $e->magnitude >= (float) config('engine.data_facts.tsunami_from', 6.5);
    }

    /** Points for being near the owner's places: the nearest counts, home most. */
    private function nearUs(Event $e): float
    {
        if ($e->latitude === null || $e->longitude === null) {
            return 0;
        }
        $this->locations ??= Location::where('is_active', true)->get(['id', 'latitude', 'longitude', 'is_home']);
        $near = self::RULES['near'];

        return (float) $this->locations->map(fn ($l) => ($l->is_home ? $near['home'] : $near['other'])
            * max(0, 1 - Geo::km((float) $l->latitude, (float) $l->longitude, $e->latitude, $e->longitude) / $near['km']))->max();
    }

    /** What kind of thing an event is: a GDACS earthquake is an earthquake. */
    public static function kindOf(Event $e): string
    {
        return $e->kind === 'gdacs' ? (self::GDACS_KINDS[$e->data['type'] ?? ''] ?? 'gdacs') : $e->kind;
    }

    /**
     * Significant events of the last hours, one per physical event: [['event', 'significance', 'kind', 'dupes' => [ids]], …],
     * most significant first. AFTERSHOCKS (and foreshocks) are not events of their own: a quake with a larger one within
     * `aftershock_km` and `aftershock_days` is left out; it only counts in the mainshock's "N aftershocks so far". A
     * mainshock older than the window stays in while its aftershocks go on, so that count stays current.
     */
    public function significant(?int $hours = null): Collection
    {
        $since = now()->subHours($hours ?? config('engine.data_facts.hours', 48));
        $min = (float) config('engine.data_facts.attach', 3);
        // GDACS dates an alert from when the hazard began (a cyclone days ago); an alert updated recently still counts
        $events = Event::whereIn('kind', ['earthquake', 'gdacs', 'fire', 'space_alert', 'outage', 'internet_outage'])
            ->where(fn ($q) => $q->where('occurred_at', '>=', $since)
                ->orWhere(fn ($q) => $q->where('kind', 'gdacs')->where('updated_at', '>=', $since)->where('occurred_at', '>=', $since->copy()->subDays(7))))
            ->get();
        $recent = $events->where('kind', 'earthquake')->filter(fn ($e) => $e->latitude !== null);
        $older = $recent->isEmpty() ? collect() : Event::where('kind', 'earthquake')->where('occurred_at', '<', $since)
            ->where('occurred_at', '>=', $since->copy()->subDays((int) config('engine.data_facts.aftershock_days', 7)))->whereNotNull('latitude')->get()
            ->filter(fn ($m) => $this->significance($m) >= $min && $recent->contains(fn ($a) => $this->follows($a, $m)));
        $scored = $events->concat($older)->map(fn (Event $e) => ['event' => $e, 'significance' => $this->significance($e), 'kind' => self::kindOf($e), 'dupes' => []])
            ->filter(fn ($x) => $x['significance'] >= $min);

        return $this->collapse($scored)->reject(fn ($x) => $this->mainshock($x['event']) !== null)->values();
    }

    /** Is $a an aftershock of $m: smaller, after it (beyond SAME_SECONDS), within aftershock_km and aftershock_days? */
    private function follows(Event $a, Event $m): bool
    {
        $dt = $a->occurred_at->getTimestamp() - $m->occurred_at->getTimestamp();

        return $a->magnitude < $m->magnitude && $dt > self::SAME_SECONDS && $dt <= 86400 * (int) config('engine.data_facts.aftershock_days', 7)
            && Geo::km($a->latitude, $a->longitude, $m->latitude, $m->longitude) <= (float) config('engine.data_facts.aftershock_km', 50);
    }

    /**
     * The quakes of $e's sequence: within aftershock_km and aftershock_days before or after it, its own duplicates
     * (within SAME_SECONDS) left out.
     */
    public function sequence(Event $e): Collection
    {
        if ($e->kind !== 'earthquake' || $e->latitude === null || ! $e->magnitude) {
            return collect();
        }
        $km = (float) config('engine.data_facts.aftershock_km', 50);
        $days = (int) config('engine.data_facts.aftershock_days', 7);
        $deg = $km / 111 + 0.01;

        return Event::where('kind', 'earthquake')->where('id', '!=', $e->id)->whereNotNull('magnitude')
            ->whereBetween('occurred_at', [$e->occurred_at->copy()->subDays($days), $e->occurred_at->copy()->addDays($days)])
            ->whereBetween('latitude', [$e->latitude - $deg, $e->latitude + $deg])->get()
            ->filter(fn ($o) => abs($o->occurred_at->getTimestamp() - $e->occurred_at->getTimestamp()) > self::SAME_SECONDS
                && Geo::km($e->latitude, $e->longitude, $o->latitude, $o->longitude) <= $km)->values();
    }

    /**
     * The larger quake this one belongs to, or null when it is the mainshock itself. Larger = higher magnitude, or the
     * same magnitude and earlier. A later, larger quake nearby makes an earlier one its foreshock: the larger takes over.
     */
    public function mainshock(Event $e): ?Event
    {
        return $this->sequence($e)->filter(fn ($o) => $o->magnitude > $e->magnitude || ($o->magnitude == $e->magnitude && $o->occurred_at < $e->occurred_at))
            ->sortByDesc('magnitude')->first();
    }

    /**
     * One physical event, one row: the same kind within SAME_SECONDS and SAME_KM (USGS listed the Bering Sea quake twice,
     * M 7.4 and M 7.5 four seconds apart; GDACS repeats USGS's quakes). The most significant is kept, then the larger.
     */
    public function collapse(Collection $items): Collection
    {
        $kept = [];
        foreach ($items->sortBy([fn ($a, $b) => $b['significance'] <=> $a['significance'], fn ($a, $b) => $b['event']->magnitude <=> $a['event']->magnitude]) as $x) {
            $e = $x['event'];
            foreach ($kept as $i => $k) {
                $o = $k['event'];
                if ($k['kind'] !== $x['kind'] || abs($o->occurred_at->getTimestamp() - $e->occurred_at->getTimestamp()) > self::SAME_SECONDS) {
                    continue;
                }
                $close = $e->latitude !== null && $o->latitude !== null
                    ? Geo::km($e->latitude, $e->longitude, $o->latitude, $o->longitude) <= self::SAME_KM
                    : $e->source_key === $o->source_key && $e->title === $o->title;
                if ($close) {
                    $kept[$i]['dupes'][] = $e->id;

                    continue 2;
                }
            }
            $kept[] = $x;
        }

        return collect($kept)->values();
    }

    // --- 2. matching ---------------------------------------------------------------------------------------------------

    /** Where an event is, as words to look for: ['places' => [specific words], 'region' => state or null, 'countries' => [map names]]. */
    public function whereabouts(Event $e): array
    {
        $d = $e->data ?? [];
        $text = match (true) {
            $e->kind === 'earthquake' => $this->place($e),
            $e->kind === 'gdacs' => implode(', ', array_filter([$d['event_name'] ?? null, $d['country'] ?? null])),
            $e->kind === 'internet_outage' => (string) ($d['country'] ?? ''),
            $e->kind === 'outage' => (string) ($d['provider'] ?? ''),
            $e->kind === 'fire' => $e->title,
            default => '',
        };
        $countries = Gazetteer::countries($text);
        $region = $e->kind === 'earthquake' ? $this->regionOf($text) : null;
        // the country's and the region's own names are not specific places (they are scored apart)
        $broad = preg_split('/[^\p{L}]+/u', mb_strtolower(Str::ascii(implode(' ', [...$countries, (string) $region]))));
        $places = [];
        foreach (preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower(Str::ascii($text))) as $w) {
            if (mb_strlen($w) >= 4 && ! is_numeric($w) && ! in_array($w, self::GENERIC, true) && ! in_array($w, $broad, true)) {
                $places[$w] = 1;
            }
        }
        if ($e->kind === 'outage' && $text !== '') {
            $places[mb_strtolower(Str::ascii($text))] = 1;   // the provider is the "place": Cloudflare
        }

        return ['places' => array_keys($places), 'region' => $region, 'countries' => $countries];
    }

    /** The region an event's place names: its last part ("…, Alaska"), else a region or big city named in it. */
    private function regionOf(string $place): ?string
    {
        $last = Str::ascii(trim(Str::afterLast($place, ',')));
        $all = array_map(fn ($r) => Str::ascii($r), [...array_values(self::ABBREVIATIONS), ...self::MX_STATES]);
        if (str_contains($place, ',') && in_array($last, $all, true) && $last !== 'Mexico') {
            return $last;
        }

        return self::regions($place)[0] ?? null;
    }

    /** Regions named in a text (case-sensitive whole words, accents ignored): "Southern California" → California. */
    public static function regions(string $text): array
    {
        static $re = null, $map = [];
        if ($re === null) {
            foreach ([...array_diff(array_values(self::ABBREVIATIONS), ['Mexico', 'Washington', 'Georgia']), ...self::MX_STATES] as $r) {
                $map[Str::ascii($r)] = Str::ascii($r);
            }
            $map += self::CITIES;
            uksort($map, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));   // "Baja California" before "California"
            $re = '/(?<![\p{L}])('.implode('|', array_map(fn ($w) => preg_quote($w, '/'), array_keys($map))).')(?![\p{L}])/u';
        }

        return preg_match_all($re, Str::ascii($text), $m) ? array_values(array_unique(array_map(fn ($w) => $map[$w], $m[1]))) : [];
    }

    /** Magnitudes a text gives: "7.4 Magnitude", "magnitude 5", "6.8-magnitude", "Mag 5", "powerful 7.4 earthquake", "M7.4". */
    public static function magnitudes(string $text): array
    {
        preg_match_all('/(?:\bmagnitude|\bmag\.?|\bM)\s*-?\s*(\d(?:\.\d+)?)(?![\d])|(?<![\d.])(\d\.\d)\s*-?\s*(?:magnitude|mag\b|earthquake|quake|temblor|tremor)/iu', $text, $m);

        return array_map('floatval', array_values(array_filter([...$m[1], ...$m[2]], fn ($x) => $x !== '')));
    }

    /** How many of the kind's words a set of tokens uses (5+ letters also as a beginning: quake → quakes). */
    private static function kindHits(array $words, array $tokens): int
    {
        $n = 0;
        foreach ($words as $k) {
            foreach ($tokens as $t => $_) {
                if ($t === $k || $t === $k.'s' || mb_strlen($k) >= 5 && str_starts_with($t, $k)) {
                    $n++;
                    break;
                }
            }
        }

        return $n;
    }

    /**
     * How well a story matches an event; 0 = not about it (see MATCH). The story's own evidence decides the time: seen
     * since the event, and a headline using a word for the kind of thing published from 2 h before to 48 h after it.
     * Only those headlines (and the title, what we know, places) are searched for place and magnitude; contradictions
     * (another country, another region of the same country) are judged on the title and places alone, because stories
     * pick up stray headlines ("Powerful 6.8 earthquake strikes Mexico" inside the Alaska story).
     */
    public function matchScore(Event $e, array $where, array $story): float
    {
        $m = self::MATCH;
        $at = $e->occurred_at->getTimestamp();
        if ($story['last']->getTimestamp() < $at) {
            return 0;   // nothing seen since the event: it is about something earlier
        }
        $words = self::KIND_WORDS[self::kindOf($e)] ?? [];
        $heads = array_values(array_filter($story['headlines'], fn ($h) => $h['at'] >= $at - 2 * 3600 && $h['at'] <= $at + 48 * 3600 && self::kindHits($words, $h['tokens'])));
        if (! $heads) {
            return 0;
        }
        [$tokens, $prefixes, $text] = [$story['tokens'], $story['prefixes'], $story['about']];
        foreach ($heads as $h) {
            [$tokens, $prefixes, $text] = [$tokens + $h['tokens'], $prefixes + $h['prefixes'], $text.' . '.$h['title']];
        }
        if ($where['countries'] && $story['countries'] && ! array_intersect($where['countries'], $story['countries'])) {
            return 0;   // a quake in Japan is not the quake in Mexico
        }
        if ($where['region'] && $story['regions'] && ! in_array($where['region'], $story['regions'], true)) {
            return 0;   // a quake in Alaska is not the quake in California
        }
        $prompt = min(array_column($heads, 'at')) - $at <= 6 * 3600 ? $m['prompt'] : 0;
        if (! $where['places'] && ! $where['region'] && ! $where['countries']) {
            return self::kindHits($words, $tokens) >= 2 ? 2.5 + $prompt : 0;   // nothing to place it by (space weather): two of its words
        }
        $place = 0;
        foreach ($where['places'] as $p) {
            if (isset($tokens[$p]) || mb_strlen($p) >= 6 && isset($prefixes[mb_substr($p, 0, 6)])) {
                $place = $m['place'];   // Kamchatka / Petropavlovsk-Kamchatsky share their first six letters
                break;
            }
        }
        $region = $where['region'] && in_array($where['region'], self::regions($text), true) ? $m['region'] : 0;
        $shared = array_intersect($where['countries'], [...$story['countries'], ...Gazetteer::countries($text)]);
        if (! $where['places'] && ! $where['region'] && $shared) {
            $place = $m['place'];   // the country IS the place (an internet outage in Egypt, a GDACS flood in Indonesia)
        }
        $country = $shared && ($place || ! $where['region']) ? $m['country'] : 0;
        if (! $place && ! $region && ! $country) {
            return 0;
        }
        $mag = 0;
        if ($e->kind === 'earthquake' && $e->magnitude) {
            $near = fn (array $ns, float $d) => collect($ns)->contains(fn ($n) => abs($n - $e->magnitude) <= $d + 0.001);
            if (($said = self::magnitudes($story['title'])) && ! $near($said, 0.5)) {
                $mag = $m['wrong_magnitude'];
            } elseif ($near(self::magnitudes($text), 0.2)) {
                $mag = $m['magnitude'];
            }
        }

        return max(0, $m['kind'] + $place + $region + $country + $mag + $prompt);
    }

    /** Lower-case words of 3+ letters, and the first six letters of the long ones. */
    private static function tokens(string $text): array
    {
        $tokens = $prefixes = [];
        foreach (preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower(Str::ascii($text))) as $w) {
            if (mb_strlen($w) >= 3) {
                $tokens[$w] = 1;
                if (mb_strlen($w) >= 6) {
                    $prefixes[mb_substr($w, 0, 6)] = 1;
                }
            }
        }

        return [$tokens, $prefixes];
    }

    /**
     * A story as the matcher sees it: what it says about itself (title, what we know, places), its identity for
     * contradictions (title and places: their regions and countries), and its dated headlines.
     *
     * @param  Collection<int, array{title: string, at: int}>  $heads
     */
    public function profile(Story $s, Collection $heads): array
    {
        $about = implode(' . ', [$s->title, ...($s->known ?? []), ...($s->places ?? [])]);
        $identity = implode(' . ', [$s->title, ...($s->places ?? [])]);
        [$tokens, $prefixes] = self::tokens($about);

        return ['story' => $s, 'title' => (string) $s->title, 'about' => $about, 'tokens' => $tokens, 'prefixes' => $prefixes, 'last' => $s->last_seen_at,
            'regions' => self::regions($identity), 'countries' => array_values(array_unique([...($s->countries ?? []), ...Gazetteer::countries($identity)])),
            'headlines' => $heads->map(fn ($h) => array_combine(['tokens', 'prefixes'], self::tokens($h['title'])) + $h)->values()->all()];
    }

    /** Live news stories seen since the earliest event: their profiles, by id, with their headlines from 2 h before it. */
    private function candidates(CarbonInterface $from): array
    {
        $stories = Story::live()->where('last_seen_at', '>=', $from)->where(fn ($q) => $q->whereNull('model')->orWhere('model', '!=', 'data'))->get();
        $items = StoryItem::whereIn('story_id', $stories->pluck('id'))->where('item_type', 'headline')->get(['story_id', 'item_id']);
        $heads = Headline::whereIn('id', $items->pluck('item_id'))->where('published_at', '>=', $from->copy()->subHours(2))
            ->get(['id', 'title', 'title_en', 'published_at'])->keyBy('id');
        $byStory = $items->groupBy('story_id');

        return $stories->mapWithKeys(fn (Story $s) => [$s->id => $this->profile($s, ($byStory[$s->id] ?? collect())
            ->map(fn ($i) => $heads[$i->item_id] ?? null)->filter()->map(fn ($h) => ['title' => $h->englishTitle(), 'at' => $h->published_at->getTimestamp()]))])->all();
    }

    // --- facts and text, by code ---------------------------------------------------------------------------------------

    public static function body(Event $e): string
    {
        return $e->kind === 'outage' ? ($e->data['provider'] ?? 'the status page') : (self::BODIES[$e->source_key] ?? (\App\Support\Sources::get($e->source_key)['name'] ?? $e->source_key));
    }

    /** A quake's place in plain words: "4 km ESE of Nueva Palestina, Mexico"; EMSC's capitals softened, US states written out. */
    private function place(Event $e): string
    {
        $p = trim((string) ($e->data['place'] ?? preg_replace('/^M\s*[\d.]+\s*-\s*/', '', $e->title)));
        if ($p === mb_strtoupper($p)) {
            $p = ucwords(mb_strtolower($p));   // EMSC: "NEAR EAST COAST OF KAMCHATKA"
        }

        return preg_replace_callback('/,\s*([A-Z]{2}|B\.C\.)$/', fn ($m) => ', '.(self::ABBREVIATIONS[$m[1]] ?? $m[1]), $p);
    }

    /** "4 km ESE of Nueva Palestina, Mexico" → ['4', 'east-southeast', 'Nueva Palestina, Mexico']; null when it is a region. */
    private function offset(string $place): ?array
    {
        return preg_match('/^([\d.]+)\s*km\s+([NSEW]{1,3})\s+of\s+(.+)$/i', $place, $m) ? [$m[1], self::COMPASS[strtoupper($m[2])] ?? $m[2], $m[3]] : null;
    }

    private static function when(CarbonInterface $at): string
    {
        return $at->copy()->utc()->format('H:i').' UTC on '.$at->copy()->utc()->format('j F Y');
    }

    /**
     * The measurement as short, separate sentences a newsreader could say. Few for a small quake (below config
     * `small_below`, 5.0: magnitude, time, where, felt reports), fuller for a big one (depth, PAGER, aftershocks; the
     * tsunami flag only from `tsunami_from`, 6.5).
     */
    public function facts(Event $e): array
    {
        $d = $e->data ?? [];
        $body = self::body($e);
        if ($e->kind === 'earthquake') {
            $place = $this->place($e);
            $off = $this->offset($place);
            $big = (float) $e->magnitude >= (float) config('engine.data_facts.small_below', 5.0);
            $f = [sprintf('%s measured the earthquake at magnitude %.1f.', $body, $e->magnitude),
                'It struck at '.self::when($e->occurred_at).'.',
                $off ? "Its epicentre was {$off[0]} km {$off[1]} of {$off[2]}." : "Its epicentre was near {$place}."];
            if ($big && isset($d['depth_km'])) {
                $f[] = sprintf('It was %d km deep.', max(1, (int) round((float) $d['depth_km'])));
            }
            if (($felt = (int) ($d['felt'] ?? 0)) > 0) {
                $f[] = $felt === 1 ? "One person reported to {$body} feeling it." : "{$felt} people reported to {$body} that they felt it.";
            }
            if ($this->tsunamiFlag($e)) {
                $f[] = "{$body} flagged it as a possible tsunami source; that flag is not a tsunami warning.";
            }
            if (! $big) {
                return $f;
            }
            if (isset(self::PAGER[$d['pager_alert'] ?? ''])) {
                $f[] = "{$body}'s PAGER alert level is {$d['pager_alert']}: ".self::PAGER[$d['pager_alert']].'.';
            }
            if ($after = $this->aftershocks($e)) {
                $f[] = $after;
            }

            return $f;
        }
        if ($e->kind === 'gdacs') {
            $type = mb_strtolower($d['type_name'] ?? 'event');
            $countries = implode(', ', array_filter(array_map('trim', explode(',', (string) ($d['country'] ?? '')))));

            return array_values(array_filter([
                "GDACS issued {$this->article($d['alert_level'] ?? '')} ".($d['alert_level'] ?? '')." alert for this {$type}.",
                ! empty($d['event_name']) ? "GDACS calls it {$d['event_name']}." : null,
                ! empty($d['severity_text']) ? "GDACS assesses it as: {$d['severity_text']}." : null,
                $countries ? "Countries affected: {$countries}." : null,
                'GDACS dates its start to '.$e->occurred_at->copy()->utc()->format('j F Y').'.',
            ]));
        }

        return ["{$body} reported: {$e->title}, at ".self::when($e->occurred_at).'.'];
    }

    private function article(string $word): string
    {
        return in_array(mb_substr($word, 0, 1), ['a', 'e', 'i', 'o', 'u'], true) ? 'an' : 'a';
    }

    /**
     * The aftershocks so far (smaller quakes after it, its sequence: aftershock_km, aftershock_days), two solutions of one
     * aftershock counted once: "12 aftershocks have been recorded so far, the largest of magnitude 5.1."
     */
    private function aftershocks(Event $e): ?string
    {
        if ($e->latitude === null || $e->magnitude < 5) {
            return null;
        }
        $after = $this->sequence($e)->filter(fn ($o) => $o->occurred_at > $e->occurred_at && $o->magnitude < $e->magnitude)->sortBy('occurred_at')->values();
        if ($after->isEmpty()) {
            return null;
        }
        $n = 0;
        $last = null;
        foreach ($after as $o) {
            $n += $last && $o->occurred_at->getTimestamp() - $last->occurred_at->getTimestamp() <= self::SAME_SECONDS
                && Geo::km($o->latitude, $o->longitude, $last->latitude, $last->longitude) <= self::SAME_KM ? 0 : 1;
            $last = $o;
        }

        return $n === 1 ? sprintf('One aftershock has been recorded so far, of magnitude %.1f.', $after->max('magnitude'))
            : sprintf('%d aftershocks have been recorded so far, the largest of magnitude %.1f.', $n, $after->max('magnitude'));
    }

    /** Title, what we know, kind and places for a story a measurement starts. */
    public function telling(Event $e, array $facts): array
    {
        $d = $e->data ?? [];
        if ($e->kind === 'earthquake') {
            $place = $this->place($e);
            $near = $this->offset($place)[2] ?? $place;
            $title = sprintf('Magnitude %.1f earthquake near %s', $e->magnitude, $near);
            $places = array_map('trim', explode(',', $near));
        } elseif ($e->kind === 'gdacs') {
            $what = $d['event_name'] ?? (($d['type_name'] ?? 'Disaster').(! empty($d['country']) ? ' in '.trim(explode(',', $d['country'])[0]) : ''));
            $title = "{$what}: GDACS ".($d['alert_level'] ?? '').' alert';
            $places = array_values(array_filter(array_map('trim', explode(',', (string) ($d['country'] ?? '')))));
        } else {
            [$title, $places] = [$e->title, []];
        }

        return ['title' => Str::limit($title, 180, '…'), 'known' => array_slice($facts, 0, 5), 'kind' => 'disaster', 'places' => array_slice($places, 0, 5),
            'countries' => array_slice(Gazetteer::countries(implode(', ', $places).' '.$title), 0, 6)];
    }

    // --- 3. the run ------------------------------------------------------------------------------------------------------

    /**
     * Work out what to do for every significant event: attach (to the news story about it), update (the data story it
     * started), start (a story of its own), merge (its data story into the news story that has formed since).
     */
    public function plan(?int $hours = null): array
    {
        $cfg = config('engine.data_facts');
        $events = $this->significant($hours);
        if ($events->isEmpty()) {
            return ['significant' => 0, 'duplicates' => 0, 'actions' => [], 'waiting' => []];
        }
        $stories = $this->candidates($events->min(fn ($x) => $x['event']->occurred_at));
        $actions = $waiting = [];
        foreach ($events as $x) {
            $e = $x['event'];
            // its foreshocks and aftershocks: what they were linked to passes to it (the larger takes over)
            $seq = $this->sequence($e)->pluck('id')->all();
            $ids = [$e->id, ...$x['dupes'], ...$seq];
            // what it is linked to already (a merge moves links along; a pointer left behind is followed)
            $linked = StoryEvent::whereIn('event_id', $ids)->get()->map(function ($l) {
                $s = Story::find($l->story_id);
                for ($i = 0; $s && $s->merged_into && $i < 5; $i++) {
                    $s = Story::find($s->merged_into);
                }

                return $s ? ['story' => $s, 'how' => $l->how] : null;
            })->filter();
            $dataStory = $linked->first(fn ($l) => $l['how'] === 'started' && $l['story']->model === 'data')['story'] ?? null;
            $where = $this->whereabouts($e);
            $matches = [];
            foreach ($stories as $p) {
                $score = $this->matchScore($e, $where, $p);
                // the story it is already linked to keeps it unless another matches clearly better
                $score += $score > 0 && $linked->contains(fn ($l) => $l['story']->id === $p['story']->id) ? 0.5 : 0;
                if ($score >= $cfg['min_match']) {
                    $matches[] = ['story' => $p['story'], 'score' => round($score, 2)];
                }
            }
            // the best match first, then the story more outlets carry, then the more important
            usort($matches, fn ($a, $b) => [$b['score'], $b['story']->sources, $b['story']->importance] <=> [$a['score'], $a['story']->sources, $a['story']->importance]);
            $best = $matches[0]['story'] ?? null;
            $facts = $this->facts($e);
            $base = ['event' => $e, 'dupes' => $x['dupes'], 'sequence' => $seq, 'significance' => $x['significance'], 'facts' => $facts];
            $age = $e->occurred_at->diffInMinutes(now());
            if ($best) {
                // other stories about the same measured event are likely the same story: a hint for the merge check, not a merge
                $actions[] = $base + ['action' => 'attach', 'story' => $best, 'score' => $matches[0]['score'], 'also' => array_slice($matches, 1)];
                if ($dataStory && $dataStory->id !== $best->id) {
                    $actions[] = $base + ['action' => 'merge', 'story' => $dataStory, 'into' => $best];
                }
            } elseif ($dataStory) {
                $actions[] = $base + ['action' => 'update', 'story' => $dataStory, 'telling' => $this->telling($e, $facts)];
            } elseif (in_array($e->kind, $cfg['start_kinds'], true)
                // significant for its exposure, or simply large: the owner wants to hear of a big quake even when it is deep and unfelt
                && ($x['significance'] >= $cfg['start'] || ($e->kind === 'earthquake' && (float) $e->magnitude >= $cfg['start_magnitude']))
                && $age >= $cfg['grace_minutes'] && $age <= $cfg['start_hours'] * 60) {
                $actions[] = $base + ['action' => 'start', 'telling' => $this->telling($e, $facts)];
            } else {
                $waiting[] = $base;   // significant, no story about it, and not (yet, or ever) one to start
            }
        }

        return ['significant' => $events->count(), 'duplicates' => $events->sum(fn ($x) => count($x['dupes'])), 'actions' => $actions, 'waiting' => $waiting];
    }

    /**
     * Plan, then act (mode act) or only advise (mode advise), recording each step in `advice`. $dry writes nothing at all.
     * Returns the counts and one line per step.
     */
    public function run(?int $hours = null, ?string $mode = null, bool $dry = false): array
    {
        $mode ??= \App\Support\Modes::get(self::PIECE);   // the review page's switch, else DATA_FACTS_MODE
        $act = $mode === 'act' && ! $dry;
        $plan = $this->plan($hours);
        $n = ['attach' => 0, 'update' => 0, 'start' => 0, 'merge' => 0];
        $lines = [];
        foreach ($plan['actions'] as $a) {
            $e = $a['event'];
            $n[$a['action']]++;
            $lines[] = $this->describe($a);
            if ($dry) {
                continue;
            }
            [$type, $id, $detail] = match ($a['action']) {
                'attach' => ['event', $e->id, ['story_id' => $a['story']->id, 'story' => $a['story']->title, 'score' => $a['score']]],
                'update' => ['event', $e->id, ['story_id' => $a['story']->id, 'title' => $a['telling']['title']]],
                'start' => ['event', $e->id, ['title' => $a['telling']['title'], 'known' => $a['telling']['known'], 'kind' => $a['telling']['kind']]],
                'merge' => ['story', $a['story']->id, ['into' => $a['into']->id, 'from' => $a['story']->title, 'into_title' => $a['into']->title, 'event_id' => $e->id]],
            };
            if ($a['action'] !== 'merge') {
                $detail += ['event' => $e->title, 'significance' => $a['significance'], 'facts' => $a['facts'], 'duplicates' => $a['dupes']];
            }
            $acting = $act && ! Advice::rejected(self::PIECE, $a['action'], $type, $id, $detail);   // never what was rejected on /review
            if ($acting) {
                $this->apply($a);
            }
            Advice::note(self::PIECE, $a['action'], $type, $id, $detail, $acting);
            foreach ($a['also'] ?? [] as $o) {
                // only proposed: StoryLinks (the merge check) or the owner decides whether the two stories are one
                [$lo, $hi] = $a['story']->id < $o['story']->id ? [$a['story'], $o['story']] : [$o['story'], $a['story']];
                Advice::note(self::PIECE, 'propose_pair', 'story', $lo->id, ['with' => $hi->id, 'a' => $lo->title, 'b' => $hi->title,
                    'why' => "both match measured event {$e->id} \"{$e->title}\"", 'event_id' => $e->id]);
            }
        }

        return ['mode' => $dry ? 'dry' : $mode, 'significant' => $plan['significant'], 'duplicates' => $plan['duplicates'], 'waiting' => count($plan['waiting'])]
            + $n + ['lines' => $lines];
    }

    /**
     * Do one piece of advice now, exactly as act mode would (the review page's Accept): the plan is worked out again
     * and the same step, if it is still in it, is applied through the same code. Returns null when done, or why not.
     */
    public function accept(Advice $advice): ?string
    {
        $event = $advice->subject_type === 'event' ? Event::find($advice->subject_id) : Event::find($advice->detail['event_id'] ?? 0);
        if (! $event) {
            return 'the measured event is no longer stored';
        }
        // far enough back to hold the event (its significance and matches are worked out as in a normal run)
        $hours = max((int) config('engine.data_facts.hours', 48), (int) ceil($event->occurred_at->diffInMinutes(now()) / 60) + 1);
        foreach ($this->plan($hours)['actions'] as $a) {
            $same = $a['action'] === $advice->action && match ($a['action']) {
                'merge' => $a['story']->id === $advice->subject_id && $a['into']->id === (int) ($advice->detail['into'] ?? 0),
                'attach', 'update' => $a['event']->id === $advice->subject_id && $a['story']->id === (int) ($advice->detail['story_id'] ?? 0),
                default => $a['event']->id === $advice->subject_id,
            };
            if ($same) {
                $this->apply($a);

                return null;
            }
        }

        return 'it no longer applies: the plan for this event has changed since (run stories:data --dry to see it now)';
    }

    private function describe(array $a): string
    {
        $e = $a['event'];
        $what = "event {$e->id} \"{$e->title}\" (significance {$a['significance']})";

        return match ($a['action']) {
            'attach' => "attach {$what} → story {$a['story']->id} \"{$a['story']->title}\" (match {$a['score']})"
                .implode('', array_map(fn ($o) => "; also matches story {$o['story']->id} (match {$o['score']}): pair proposed to the merge check", $a['also'])),
            'update' => "update data story {$a['story']->id} from {$what}",
            'start' => "start a story \"{$a['telling']['title']}\" from {$what}",
            'merge' => "merge data story {$a['story']->id} into story {$a['into']->id} \"{$a['into']->title}\" ({$what})",
        }.($a['action'] === 'merge' ? '' : "\n      ".implode("\n      ", $a['facts']));
    }

    private function apply(array $a): void
    {
        $e = $a['event'];
        switch ($a['action']) {
            case 'attach':
                $this->attach($a['story'], $e, $a, $a['score'], 'match');
                break;
            case 'update':
                $a['story']->update(['title' => $a['telling']['title'], 'known' => $a['telling']['known'], 'places' => $a['telling']['places']]);
                $this->attach($a['story'], $e, $a, 0, 'started');
                break;
            case 'start':
                $t = $a['telling'];
                $s = Story::create(['title' => $t['title'], 'known' => $t['known'], 'kind' => $t['kind'], 'places' => $t['places'], 'countries' => $t['countries'],
                    'first_seen_at' => $e->occurred_at, 'last_seen_at' => $e->occurred_at, 'confirmed_at' => now(),   // measured by an official body
                    'happened_on' => $e->occurred_at->toDateString(), 'written_at' => now(), 'model' => 'data', 'status' => 'breaking', 'sources' => 0]);
                $this->attach($s, $e, $a, 0, 'started');
                self::refreshStory($s);
                break;
            case 'merge':
                Stories::merge($a['story'], $a['into']);
                break;
        }
    }

    /**
     * Link an event to a story and write its measurement as data facts. The facts of this event (and of its duplicates)
     * that are no longer true are removed first: a magnitude revised from 7.4 to 7.5 replaces, it does not add.
     */
    private function attach(Story $s, Event $e, array $a, float $score, string $how): void
    {
        $seq = $a['sequence'] ?? [];
        $ids = [$e->id, ...$a['dupes'], ...$seq];
        $link = StoryEvent::firstOrNew(['story_id' => $s->id, 'event_id' => $e->id]);
        $new = ! $link->exists;
        $link->fill(['score' => $score, 'significance' => $a['significance'], 'how' => $link->how ?? $how])->save();
        StoryEvent::where('story_id', $s->id)->whereIn('event_id', $a['dupes'])->delete();
        if ($seq) {
            // a foreshock or aftershock linked on its own earlier (anywhere) gives way to the mainshock: it only counts in its facts
            StoryEvent::whereIn('event_id', $seq)->delete();
            StoryFact::where('tier', 'data')->where('story_id', '!=', $s->id)->whereIn('event_id', $seq)->delete();
        }
        $keep = array_map(fn ($t) => StoryFact::fingerprint(trim(preg_replace('/\s+/', ' ', $t))), $a['facts']);
        StoryFact::where('story_id', $s->id)->where('tier', 'data')->whereIn('event_id', $ids)->whereNotIn('fingerprint', $keep)->delete();
        foreach ($a['facts'] as $t) {
            StoryFact::record($s->id, $t, ['tier' => 'data', 'source_name' => self::body($e), 'url' => $e->url, 'event_id' => $e->id]);
        }
        if ($new && $how === 'match' && $s->written_at && $s->model !== 'data') {
            $s->update(['written_at' => null]);   // tell it again, now with the measured facts
        }
    }

    /**
     * Importance and state of a story a measurement started, which has no headlines for Stories::refresh() to count:
     * the event's significance × `importance`, fading as news does (e-folding 24 h). A 7.4 (6.4 points) starts near 10,
     * about where a story five outlets carry starts.
     */
    public static function refreshStory(Story $s): void
    {
        $links = StoryEvent::where('story_id', $s->id)->get();
        $events = Event::whereIn('id', $links->pluck('event_id'))->get();
        if ($events->isEmpty()) {
            return;
        }
        $at = $events->max('occurred_at');
        $age = max(0, $at->diffInMinutes(now()) / 60);
        $s->update(['importance' => round($links->max('significance') * config('engine.data_facts.importance', 1.5) * exp(-$age / 24), 2),
            'last_seen_at' => max($s->last_seen_at, $at),
            'status' => $age < 2 ? 'breaking' : ($age < 6 ? 'developing' : ($age < 24 ? 'steady' : 'fading'))]);
    }
}
