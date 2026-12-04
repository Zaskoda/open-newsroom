<?php

namespace App\Support;

use App\Models\Headline;
use App\Models\Location;
use App\Models\PlaceEvent;
use App\Models\Snapshot;
use App\Models\WikiEvent;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * What is going on at a place beyond its weather (the places batch; docs/SHOWS.md, "What a place report contains"):
 * its local news (Google News for that place, Wikipedia's Current events naming it), what is coming up (Wikidata's
 * recurring events, the Wikivoyage guide's events), a public holiday soon, delays at its airport, and the guide's
 * own description of what happens there. The owner: "they're all very active places… what big events are coming up?"
 *
 *   gather()     everything for one place (impure: the tables and snapshots); the place page and the lookup use it whole
 *   sentences()  what a show says of it (pure: tests/Feature/PlacesBatchTest): at most $max short sentences, written
 *                from data in code; a holiday is said once per country per show (every US place would say Thanksgiving)
 *
 * News is attributed to its outlet, never to the aggregator that found it (Google News, Upstract).
 */
class Happenings
{
    /** Aggregators: never named as the source of a news item. */
    private const NOT_OUTLETS = '/^(google news|upstract|yahoo news|msn|news break|newsbreak|ground news)$/i';

    /** Everything for one place. $alsoIds: places folded into its report (a city into the village next to it): their news counts too. */
    public static function gather(Location $loc, array $alsoIds = [], ?CarbonInterface $now = null): array
    {
        $now ??= now($loc->timezone ?: 'UTC');
        $c = config('engine.places');
        $places = Location::whereIn('id', array_unique([$loc->id, ...$alsoIds]))->get();
        $headlines = self::headlines($places, $now, (int) ($c['news']['days'] ?? 7));
        $events = self::events($loc, $now);
        $guide = Snapshot::get('place_guide', 'loc_'.$loc->id)?->data;

        return [
            'news' => self::pickNews($headlines, $places, $now, (int) ($c['news']['fresh_hours'] ?? 48)),
            'headlines' => $headlines->take(6)->map(fn ($x) => ['title' => $x['title'], 'outlet' => $x['outlet'] ?: null, 'at' => $x['at']->toIso8601String(),
                'url' => $x['url'], 'source' => $x['source']])->values()->all(),
            'event' => collect($events)->first(fn ($e) => $e['in_days'] <= (int) ($c['events']['ahead_days'] ?? 60)),
            'events' => array_slice($events, 0, 6),
            'holiday' => self::holiday($loc, $now, (int) ($c['holidays']['ahead_days'] ?? 14)),
            'guide' => $guide && ! empty($guide['text']) ? $guide : null,
            'travel' => PlaceReports::airport($loc),
        ];
    }

    /**
     * What a show says (pure). $h: gather()'s result. At most $max sentences, in this order of preference: the news
     * item, then a holiday within three days, then the next event, then a later holiday. $said remembers holidays
     * already said in this show (by country). Returns [['kind' => news|event|holiday, 'text' => spoken, 'item' => screen]].
     */
    public static function sentences(array $h, CarbonInterface $now, int $max = 2, array &$said = []): array
    {
        $out = [];
        if ($n = $h['news'] ?? null) {
            $out[] = ['kind' => 'news', 'text' => "{$n['outlet']} reports: ".Say::sentence($n['title'], 16), 'item' => 'News: '.rtrim(Say::sentence($n['title'], 12), '.').' ('.$n['outlet'].')'];
        }
        $hol = $h['holiday'] ?? null;
        if ($hol && isset($said['holiday:'.$hol['country']])) {
            $hol = null;   // said already at an earlier place of the same country
        }
        $holiday = $hol ? ['kind' => 'holiday', 'text' => self::holidayText($hol, $now), 'item' => 'Holiday: '.$hol['name'].' · '.Carbon::parse($hol['date'])->format('M j')] : null;
        $event = ($e = $h['event'] ?? null) ? ['kind' => 'event', 'text' => self::eventText($e, $now), 'item' => 'Coming up: '.$e['name'].' · '.$e['when_short']] : null;
        $soon = $hol && Carbon::parse($hol['date'], $now->getTimezone())->startOfDay()->diffInDays($now->copy()->startOfDay(), true) <= 3;
        foreach ($soon ? [$holiday, $event] : [$event, $holiday] as $x) {
            if ($x) {
                $out[] = $x;
            }
        }
        $out = array_slice($out, 0, $max);
        foreach ($out as $x) {
            if ($x['kind'] === 'holiday') {
                $said['holiday:'.$hol['country']] = true;
            }
        }

        return $out;
    }

    /** "Saturday is Independence Day, a public holiday in Mexico." / "Today is Thanksgiving Day, a public holiday." */
    public static function holidayText(array $hol, CarbonInterface $now): string
    {
        $d = Carbon::parse($hol['date'], $now->getTimezone())->startOfDay();
        $days = (int) $now->copy()->startOfDay()->diffInDays($d, false);
        $when = match (true) {
            $days === 0 => 'Today', $days === 1 => 'Tomorrow', $days < 7 => $d->format('l'), default => $d->format('F j'),
        };

        return "{$when} is {$hol['name']}, a public holiday".($hol['country_name'] ? " in {$hol['country_name']}" : '').'.';
    }

    /** "Coming up on Saturday: the Breckenridge Festival of Film." / "Coming up in March: South by Southwest." */
    public static function eventText(array $e, CarbonInterface $now): string
    {
        return 'Coming up '.$e['when'].': '.$e['name'].'.';
    }

    // --- the data (impure) -----------------------------------------------------------------------------------------

    /**
     * The place's news of the last $days, newest first: its own Google News search (`place_news`, by location_id) and
     * Wikipedia's Current events entries naming it (its name or aliases; its region too when no other active place
     * shares that region, so Colorado's news is not pinned on one ski area). Each: title, outlet, at, url, source, names.
     */
    public static function headlines(Collection $places, CarbonInterface $now, int $days = 7): Collection
    {
        $since = $now->copy()->subDays($days);
        $names = $places->flatMap(fn ($l) => self::names($l))->unique()->values()->all();
        $own = Headline::where('source_key', 'place_news')->whereIn('location_id', $places->pluck('id'))->where('published_at', '>=', $since)
            ->orderByDesc('published_at')->limit(60)->get()
            ->map(fn ($h) => ['title' => $h->englishTitle(), 'english' => $h->language === 'en' || $h->title_en, 'outlet' => trim((string) $h->summary),
                'at' => $h->published_at, 'url' => $h->url, 'source' => 'Google News search', 'names' => self::mentions($h->englishTitle().' '.$h->title, $names)]);
        $wiki = $names ? WikiEvent::where('date', '>=', $since->toDateString())->orderByDesc('date')->limit(400)->get()
            ->map(fn ($w) => ['w' => $w, 'names' => self::mentions($w->text.' '.implode(' ', $w->links ?? []), $names)])
            ->filter(fn ($x) => $x['names'])
            ->map(fn ($x) => ['title' => $x['w']->text, 'english' => true, 'outlet' => trim((string) ($x['w']->sources[0]['name'] ?? '')),
                'at' => Carbon::parse($x['w']->date)->endOfDay()->min(now()), 'url' => $x['w']->sources[0]['url'] ?? null,
                'source' => 'Wikipedia Current events', 'names' => $x['names']]) : collect();

        return $own->concat($wiki)->reject(fn ($x) => preg_match(self::NOT_OUTLETS, $x['outlet']))
            ->unique(fn ($x) => mb_strtolower(mb_substr($x['title'], 0, 60)))->sortByDesc('at')->values();
    }

    /** The news item a show may say: fresh, in English, naming the place, from a named outlet, not sport. Newest. */
    public static function pickNews(Collection $headlines, Collection $places, CarbonInterface $now, int $hours = 48): ?array
    {
        $x = $headlines->first(fn ($x) => $x['english'] && $x['names'] && $x['outlet'] !== '' && $x['at']->gte($now->copy()->subHours($hours))
            && ! Sports::is($x['title']) && mb_strlen($x['title']) >= 20);

        return $x ? ['title' => rtrim($x['title'], '. '), 'outlet' => $x['outlet'], 'at' => $x['at']->toIso8601String(), 'url' => $x['url'], 'source' => $x['source']] : null;
    }

    /** Names that count as naming the place: name and aliases (4+ letters), and the region when it is the place's alone. */
    public static function names(Location $loc): array
    {
        $names = array_filter($loc->newsNames(), fn ($n) => mb_strlen($n) >= 4);
        $region = trim((string) $loc->region);
        if (mb_strlen($region) >= 4 && Location::where('is_active', true)->where('region', $region)->where('country', $loc->country)->count() === 1) {
            $names[] = $region;
        }

        return array_values(array_unique($names));
    }

    private static function mentions(string $text, array $names): array
    {
        return array_values(array_filter($names, fn ($n) => preg_match('/(?<![\p{L}])'.preg_quote($n, '/').'(?![\p{L}])/iu', $text)));
    }

    /**
     * What is coming up at a place, soonest first (dated or with a month; undated ones are left out): each with name,
     * date|null, month|null, in_days, when ("on Saturday", "on December 12", "in March", "this month"), when_short,
     * url, source.
     */
    public static function events(Location $loc, CarbonInterface $now): array
    {
        $today = $now->copy()->startOfDay();
        $rows = PlaceEvent::where('location_id', $loc->id)->get()->map(fn ($e) => [$e, $e->next($today)])->filter(fn ($x) => $x[1])
            ->sortBy(fn ($x) => [$x[1][2], $x[0]->starts_on ? 0 : 1, $x[0]->source === 'wikidata' ? 0 : 1])
            ->unique(fn ($x) => mb_strtolower(preg_replace('/^(the|\d{4})\s+|\s+\d{4}$/i', '', $x[0]->name)));

        return $rows->map(function ($x) use ($today) {
            [$e, [$date, $month, $sort]] = $x;
            $days = (int) $today->diffInDays(Carbon::parse($sort, $today->getTimezone()), false);
            $when = $date ? ($days === 0 ? 'today' : ($days === 1 ? 'tomorrow' : ($days < 7 ? 'on '.$date->format('l') : 'on '.$date->format('F j'))))
                : ($month === $today->month ? 'this month' : 'in '.Carbon::create(2000, $month, 1)->format('F'));

            return ['name' => $e->name, 'date' => $date?->toDateString(), 'month' => $month, 'in_days' => max(0, $days), 'when' => $when,
                'when_short' => $date ? $date->format('M j') : Carbon::create(2000, $month, 1)->format('F'), 'url' => $e->url, 'source' => $e->source,
                'approx' => ! $date && ($e->data['how'] ?? null) === 'editions'];
        })->values()->all();
    }

    /** The next national public holiday in the place's country within $days (Feeds\PlaceHolidays), or null. */
    public static function holiday(Location $loc, CarbonInterface $now, int $days = 14): ?array
    {
        $cc = strtoupper((string) $loc->country);
        if ($cc === '') {
            return null;
        }
        $today = $now->toDateString();
        $until = $now->copy()->addDays($days)->toDateString();
        foreach ([$now->year, $now->year + 1] as $y) {
            foreach (Snapshot::get('place_holidays', "{$cc}-{$y}")?->data ?? [] as $h) {
                if (($h['global'] ?? true) && $h['date'] >= $today && $h['date'] <= $until) {
                    return ['name' => $h['name'], 'local' => $h['localName'] ?? null, 'date' => $h['date'], 'country' => $cc,
                        'country_name' => Gazetteer::byIso($cc) === 'United States of America' ? 'the United States' : Gazetteer::byIso($cc)];
                }
            }
        }

        return null;
    }
}
