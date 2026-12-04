<?php

namespace App\Feeds;

use App\Models\Location;
use App\Models\PlaceEvent;
use App\Models\Snapshot;
use App\Support\Profiles;
use App\Support\Sports;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Recurring events at each place, from Wikidata (festivals, fairs, carnivals, marathons, conventions, races…), into
 * `place_events` with the next date when one can be worked out (docs/SOURCES.md, "Per place").
 *
 * POLITE BY DESIGN: the public SPARQL endpoint is shared and often overloaded (on 2026-11-30 it answered 429 with
 * "1 request a minute" and Retry-After: 1000). So: ONE place a run (one SPARQL query, small LIMIT), each place once a
 * week (`places.events.every_days`), a 429/503 pauses the whole source until its Retry-After (at least 30 minutes),
 * and the item of a place is found ONCE through the ordinary Wikidata search API (not SPARQL) and kept in
 * `locations.wikidata` (set it by hand to override a wrong match, "-" for none).
 *
 * When it comes, in order: a date of its own in the future (P580/P585); a fixed day in the year (P837); a month of
 * the year (P2922); the month of its latest edition (an item with P179 "part of the series" = it) when that edition
 * was in the last three years ("usually in March"); else no date (kept, never said).
 */
class WikidataEvents extends Fetcher
{
    /** ISO country => Wikidata item, to narrow the search for a place to its country. */
    private const COUNTRIES = ['US' => 'Q30', 'MX' => 'Q96', 'CA' => 'Q16', 'CO' => 'Q739', 'BR' => 'Q155', 'UY' => 'Q77', 'CZ' => 'Q213',
        'GB' => 'Q145', 'DE' => 'Q183', 'NO' => 'Q20', 'PT' => 'Q45', 'SE' => 'Q34', 'MA' => 'Q1028', 'ZA' => 'Q258', 'CN' => 'Q148',
        'JP' => 'Q17', 'MY' => 'Q833', 'TH' => 'Q869', 'VN' => 'Q881', 'FR' => 'Q142', 'BT' => 'Q917', 'CL' => 'Q298'];

    /** The kinds of item that are events worth saying (on the class's English label, whole words). */
    public const KINDS = '/\b(festivals?|fairs?|carnivals?|marathons?|parades?|fiestas?|ferias?|celebrations?|races?|grand prix|rodeos?|conventions?|'
        .'competitions?|tournaments?|championships?|exhibitions?|expos?|shows?|cups?|recurring events?|annual events?|festivities|holidays?|regattas?|pilgrimages?)\b/i';

    /** …but not these (a TV show is not on in the town square). */
    private const NOT_KINDS = '/\b(television|radio|talk show|game show|web series|podcast|album|song|venue|building|organi[sz]ation|online)\b/i';

    public function fetch(): int
    {
        $c = config('engine.places.events');
        $state = Snapshot::get($this->key, 'state')?->data ?? [];
        if (($state['until'] ?? 0) > now()->getTimestamp()) {
            return 0;   // the endpoint asked us to wait
        }
        $loc = Location::ordered()->get()->reject(fn ($l) => $l->wikidata === '-')
            ->filter(fn ($l) => ($state[$l->id] ?? 0) <= now()->getTimestamp() - $c['every_days'] * 86400)->sortBy(fn ($l) => $state[$l->id] ?? 0)->first();
        if (! $loc) {
            return 0;
        }
        try {
            $qid = $loc->wikidata ?: $this->resolve($loc);
            $loc->update(['wikidata' => $qid ?? '-']);
            $n = 0;
            if ($qid) {
                usleep((int) ($c['pause_ms'] ?? 1000) * 1000);
                $res = self::once()->timeout(70)->withHeaders(['Accept' => 'application/sparql-results+json'])
                    ->get('https://query.wikidata.org/sparql', ['query' => self::query($qid, (int) $c['limit'])]);
                if (in_array($res->status(), [429, 503], true)) {
                    $state['until'] = now()->getTimestamp() + max(1800, (int) $res->header('Retry-After'));
                    Snapshot::put($this->key, 'state', $state);

                    return 0;
                }
                $res->throw();
                $n = self::store($loc, self::parse($res->json() ?? [], now($loc->timezone ?: 'UTC')));
            }
            $state[$loc->id] = now()->getTimestamp();
            Snapshot::put($this->key, 'state', $state);

            return $n;
        } catch (Throwable $e) {
            $state[$loc->id] = now()->getTimestamp() - ($c['every_days'] - 1) * 86400;   // try this place again tomorrow, not every run
            Snapshot::put($this->key, 'state', $state);
            throw new RuntimeException($loc->name.': '.$e->getMessage(), 0, $e);
        }
    }

    /**
     * The place's Wikidata item by the search API: its name, in its country; for a ski place the result described as a
     * ski area, else the first described as a city, town, municipality or the like, else the first. Null: none.
     */
    public function resolve(Location $loc): ?string
    {
        $country = self::COUNTRIES[strtoupper((string) $loc->country)] ?? null;
        $res = self::once()->get('https://www.wikidata.org/w/api.php', ['action' => 'query', 'list' => 'search', 'format' => 'json', 'srlimit' => 5,
            'srprop' => 'snippet', 'srsearch' => $loc->name.($country ? " haswbstatement:P17={$country}" : '')])->throw()->json();
        $hits = collect($res['query']['search'] ?? [])->map(fn ($h) => ['id' => $h['title'], 'about' => strip_tags($h['snippet'] ?? '')]);
        $ski = in_array('snow', Profiles::for($loc)['sports'], true) && ! in_array($loc->name, ['Whistler', 'Chamonix'], true);
        $hit = ($ski ? $hits->first(fn ($h) => preg_match('/\bski\b/i', $h['about'])) : null)
            ?? $hits->first(fn ($h) => preg_match('/\b(city|town|municipality|village|capital|seat|commune|resort|island|community|district|metropolis|borough)\b/i', $h['about']))
            ?? $hits->first();

        return $hit && preg_match('/^Q\d+$/', $hit['id']) ? $hit['id'] : null;
    }

    /** One query: events located in the item (P276) or in its territory (P131), whose kind reads as an event. */
    public static function query(string $qid, int $limit = 40): string
    {
        return <<<SPARQL
            SELECT ?e ?eLabel (SAMPLE(?cl) AS ?class) (SAMPLE(?dayL) AS ?day) (SAMPLE(?mo) AS ?month) (MAX(?st) AS ?start) (MAX(?ed) AS ?last) (SAMPLE(?art) AS ?article) WHERE {
              { ?e wdt:P276 wd:{$qid} } UNION { ?e wdt:P131 wd:{$qid} }
              ?e wdt:P31 ?c . ?c rdfs:label ?cl . FILTER(LANG(?cl) = "en")
              FILTER(REGEX(?cl, "festival|fair|carnival|marathon|parade|fiesta|feria|celebration|race|grand prix|rodeo|convention|competition|tournament|championship|exhibition|expo|show|cup|recurring|annual|festivit|holiday|regatta|pilgrimage", "i"))
              FILTER NOT EXISTS { ?e wdt:P576 ?ended }
              OPTIONAL { ?e wdt:P837 ?d . ?d rdfs:label ?dayL . FILTER(LANG(?dayL) = "en") }
              OPTIONAL { ?e wdt:P2922 ?m . ?m wdt:P1545 ?mo }
              OPTIONAL { ?e wdt:P580|wdt:P585 ?st }
              OPTIONAL { ?x wdt:P179 ?e . ?x wdt:P580|wdt:P585 ?ed }
              OPTIONAL { ?art schema:about ?e ; schema:isPartOf <https://en.wikipedia.org/> }
              SERVICE wikibase:label { bd:serviceParam wikibase:language "en,es,mul". }
            } GROUP BY ?e ?eLabel LIMIT {$limit}
            SPARQL;
    }

    /**
     * SPARQL JSON → events: [name, starts_on|null, month|null, url, data {qid, class, how}]. Past one-off events and
     * items without a name are dropped; an undated recurring one is kept with neither date nor month.
     */
    public static function parse(array $json, CarbonInterface $now): array
    {
        $today = $now->copy()->startOfDay();
        $out = [];
        foreach ($json['results']['bindings'] ?? [] as $b) {
            $v = fn (string $k) => isset($b[$k]['value']) ? (string) $b[$k]['value'] : null;
            $qid = basename((string) $v('e'));
            $name = trim((string) $v('eLabel'));
            $class = (string) $v('class');
            // sport is left out as everywhere (the house rule: Support/Sports); a marathon is a city's day, not sport
            if ($name === '' || preg_match('/^Q\d+$/', $name) || ! preg_match(self::KINDS, $class) || preg_match(self::NOT_KINDS, $class)
                || Sports::is($name, $class)) {
                continue;
            }
            $date = $month = null;
            $how = null;
            $start = self::date($v('start'));
            $last = self::date($v('last'));
            foreach ([$start, $last] as $d) {   // a date of its own, or a coming edition, within the next 13 months
                if ($d && $d->gte($today) && $d->lte($today->copy()->addMonths(13))) {
                    [$date, $how] = [$d, $d === $start ? 'date' : 'edition'];
                    break;
                }
            }
            if (! $date && ($day = self::dayInYear((string) $v('day'), $today))) {
                [$date, $how] = [$day, 'day'];
            }
            if (! $date && ($m = (int) $v('month')) >= 1 && $m <= 12) {
                [$month, $how] = [$m, 'month'];
            }
            if (! $date && ! $month && $last && $last->gte($today->copy()->subYears(3))) {
                [$month, $how] = [$last->month, 'editions'];   // "usually in March"
            }
            if (! $date && (($start && ! $last && ! $v('day') && ! $month) || preg_match('/^\d{4}\b|\b\d{4}$/', $name))) {
                continue;   // a one-off that has happened (a conference in 2014), or one past edition ("1978 US Badminton Championships")
            }
            $out[] = ['name' => mb_substr($name, 0, 250), 'starts_on' => $date?->toDateString(), 'month' => $month,
                'url' => $v('article') ?? "https://www.wikidata.org/wiki/{$qid}", 'data' => ['qid' => $qid, 'class' => $class, 'how' => $how]];
        }

        return $out;
    }

    /** Replace the place's Wikidata events with these. */
    public static function store(Location $loc, array $events): int
    {
        DB::transaction(function () use ($loc, $events) {
            PlaceEvent::where('location_id', $loc->id)->where('source', 'wikidata')->delete();
            foreach ($events as $e) {
                PlaceEvent::create($e + ['location_id' => $loc->id, 'source' => 'wikidata']);
            }
        });

        return count($events);
    }

    /** A client that asks once: no automatic retries against a service that is asking us to slow down. */
    private static function once(): PendingRequest
    {
        return Http::withUserAgent(config('engine.user_agent'))->timeout(30)->connectTimeout(10)
            ->withOptions(['force_ip_resolve' => 'v4']);
    }

    private static function date(?string $iso): ?Carbon
    {
        // SPARQL drops a date's precision: a year alone comes as "2026-01-01T00:00:00Z", so 1 January is read as "only the
        // year is known" (no date, no month); a negative or odd value is no date either
        return $iso && preg_match('/^\d{4}-\d\d-\d\d/', $iso) && ! str_contains($iso, '-01-01T00:00:00') ? Carbon::parse(substr($iso, 0, 10))->startOfDay() : null;
    }

    /** "December 25" / "25 December" → its next date from $today. */
    private static function dayInYear(string $label, CarbonInterface $today): ?Carbon
    {
        if (! preg_match('/^(?:([A-Z][a-z]+) (\d{1,2})|(\d{1,2}) ([A-Z][a-z]+))$/', trim($label), $m)) {
            return null;
        }
        try {
            $d = Carbon::createFromFormat('F j Y', ($m[1] ?: $m[4]).' '.($m[2] ?: $m[3]).' '.$today->year)->startOfDay();
        } catch (Throwable) {
            return null;
        }

        return $d->lt($today) ? $d->addYear() : $d;
    }
}
