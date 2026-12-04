<?php

namespace App\Support;

use App\Models\Broadcast;
use App\Models\Event;
use App\Models\Location;
use App\Models\LogEntry;
use App\Models\Metric;
use App\Models\Snapshot;
use App\Models\Story;
use App\Services\Stories;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * On the Hour (`show = hourly`; docs/SHOWS-BIBLE.md): only what changed in the last hour, from data already kept, no
 * model. Very pithy: a sentence is long.
 *
 *   changes($since, $until, $lastWarnings)  every change in the window: [kind, rank, key, text, time, image?, figure?, pin?]
 *   rank($items, $said, $max)               de-duplicated, minus what was said in the last hours, most important first
 *   script($items, $at)                     the lines: "Ten o'clock. Three things changed. One: …" … "That's the hour."
 *
 * Ranks (the bible's order): 1 critical log entries and breaking stories · 2 warnings at Here · 3 quakes · 4 story
 * moves · 5 markets (Bitcoin first) · 6 the rest · 7 our own (always last).
 */
class Hourly
{
    /** What a market is called aloud, how its price is said, and the exchange whose hours count (null: none). */
    public const MARKETS = [
        'BTC-USD' => ['Bitcoin', 'dollars', -2, null],
        '^GSPC' => ['The S&P 500', '', 0, 'America/New_York'],
        '^IXIC' => ['The Nasdaq', '', 0, 'America/New_York'],
        '^MXX' => ["Mexico's IPC", '', 0, 'America/Mexico_City'],
        'CL=F' => ['Oil', 'dollars', 0, null],
        'GC=F' => ['Gold', 'dollars', 0, null],
        'MXN=X' => ['The dollar', 'pesos', 2, null],
    ];

    public const STORM = [2 => 'moderate', 3 => 'strong', 4 => 'severe', 5 => 'extreme'];

    /** How long said items are remembered (hours): never the same item two hours running. */
    public const MEMORY_HOURS = 12;

    /** Every change in the window. $lastWarnings: the warnings active at the last check (null: unknown). */
    public static function changes(CarbonInterface $since, CarbonInterface $until, ?array $lastWarnings = null): array
    {
        return array_merge(
            self::stories($since, $until),
            self::log($since, $until),
            self::markets($until),
            self::warnings($since, $until, $lastWarnings),
            self::quakes($since, $until),
            self::sky($since, $until),
            self::own($since, $until),
        );
    }

    /** Keys said by On the Hour lately. */
    public static function said(CarbonInterface $until): array
    {
        return Broadcast::where('show', 'hourly')->where('created_at', '>=', $until->copy()->subHours(self::MEMORY_HOURS))->get()
            ->flatMap(fn ($b) => $b->data['said'] ?? [])->unique()->values()->all();
    }

    /** De-duplicated, unsaid, ranked, at most $max (our own always last). */
    public static function rank(array $items, array $said, ?int $max = null): array
    {
        $max ??= (int) config('shows.shows.hourly.max_items', 5);
        $items = array_values(array_filter($items, fn ($i) => ! in_array($i['key'], $said, true)));
        usort($items, fn ($a, $b) => [$a['rank'], $a['order'] ?? 0, -($a['time'] ?? 0)] <=> [$b['rank'], $b['order'] ?? 0, -($b['time'] ?? 0)]);
        $out = [];
        foreach ($items as $it) {
            foreach ($out as $kept) {
                // stories and the log often tell the same news; markets, warnings and quakes are distinct by nature
                if (in_array($it['kind'], ['story', 'log'], true) && in_array($kept['kind'], ['story', 'log'], true) && self::same($kept['text'], $it['text'])) {
                    continue 2;
                }
            }
            $out[] = $it;
        }

        return array_slice($out, 0, $max);
    }

    /** Two items about the same thing: half or more of their longer words shared. */
    public static function same(string $a, string $b): bool
    {
        $w = fn ($s) => array_unique(array_filter(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($s)), fn ($x) => mb_strlen($x) >= 4));
        $x = $w($a);
        $y = $w($b);
        if (! $x || ! $y) {
            return false;
        }

        return count(array_intersect($x, $y)) / min(count($x), count($y)) >= 0.5;
    }

    /** The lines: [['text', 'kind' => open|item|out, 'item' => item|null, 'n']]. */
    public static function script(array $items, CarbonInterface $at): array
    {
        $n = count($items);
        $h = $at->hour;
        $clock = $h === 0 ? 'Midnight.' : ($h === 12 ? 'Noon.' : Say::capWords($h % 12 ?: 12)." o'clock.");
        $lines = [['kind' => 'open', 'n' => 0, 'item' => null,
            'text' => $clock.' '.($n === 1 ? 'One thing changed.' : Say::capWords($n).' things changed.')]];
        foreach ($items as $k => $it) {
            $text = $it['text'];
            if ($n >= 3) {
                // "Three: a winter weather advisory…" (an article after the colon is lower case; a name stays)
                $text = Say::capWords($k + 1).': '.self::lower($text);
            } elseif ($n === 2 && $k === 1 && $it['kind'] === 'own') {
                $text = 'And '.self::lower($text);
            }
            $lines[] = ['kind' => 'item', 'n' => $k + 1, 'item' => $it, 'text' => $text];
        }
        $lines[] = ['kind' => 'out', 'n' => 0, 'item' => null, 'text' => "That's the hour."];

        return $lines;
    }

    /** An opening article lower case after "One:" or "And", unless it begins a name ("The Long Way Round"). */
    public static function lower(string $text): string
    {
        return preg_match('/^(A|An|The) \p{Ll}/u', $text) ? lcfirst($text) : $text;
    }

    /** The presenter for an hour at home (config shows.hourly.presenters: id => [from hour, to hour], wrapping midnight). */
    public static function presenter(int $hour): string
    {
        foreach (config('shows.shows.hourly.presenters', ['robin' => [5, 12], 'dash' => [13, 20], 'nyx' => [21, 4]]) as $id => [$from, $to]) {
            if ($from <= $to ? $hour >= $from && $hour <= $to : $hour >= $from || $hour <= $to) {
                return $id;
            }
        }

        return 'nyx';
    }

    // --- the kinds ---------------------------------------------------------------------------------------------------

    /** A story broke (became breaking, or was first seen, in the window, and is in the top) or moved (a development). */
    public static function stories(CarbonInterface $since, CarbonInterface $until): array
    {
        $top = Stories::top(12)->pluck('id')->all();
        $out = [];
        $live = Story::live()->where(fn ($q) => $q->whereIn('id', $top)->orWhereNotNull('last_aired_at'))->get();
        foreach ($live as $s) {
            if (\App\Support\Kinds::leftOut($s->kind)) {
                continue;
            }
            $inTop = in_array($s->id, $top, true);
            $broke = $inTop && (($s->status === 'breaking' && $s->confirmed_at && $s->confirmed_at->between($since, $until))
                || ($s->first_seen_at->between($since, $until) && $s->written_at));
            $image = is_array($s->image) ? ($s->image['url'] ?? null) : null;
            if ($broke) {
                $out[] = ['kind' => 'story', 'rank' => 1, 'key' => "story:{$s->id}", 'text' => self::headline($s), 'time' => ($s->confirmed_at ?? $s->first_seen_at)->getTimestamp(),
                    'image' => $image, 'story_id' => $s->id];
            } elseif ($s->developed_at && $s->developed_at->between($since, $until) && ($fact = $s->known[0] ?? null)) {
                $out[] = ['kind' => 'story', 'rank' => 4, 'key' => "story:{$s->id}:moved:".$s->developed_at->getTimestamp(), 'text' => Say::sentence($fact),
                    'time' => $s->developed_at->getTimestamp(), 'image' => $image, 'story_id' => $s->id];
            }
        }

        // our own news ("the midday edition is ready") rides along; it never makes an episode by itself
        if ($out && ! array_filter($out, fn ($i) => $i['kind'] !== 'own')) {
            return [];
        }

        return $out;
    }

    /** A title as a sentence; a Title Cased One reads better as its first known fact. */
    public static function headline(Story $s): string
    {
        $words = array_filter(preg_split('/\s+/', $s->title), fn ($w) => mb_strlen($w) >= 4);
        $caps = array_filter($words, fn ($w) => preg_match('/^\p{Lu}/u', $w));
        if ($words && count($caps) / count($words) >= 0.7 && ! empty($s->known[0])) {
            return Say::sentence($s->known[0]);
        }

        return Say::sentence($s->title);
    }

    /** New situation-log entries of level important (2) or critical (3). */
    public static function log(CarbonInterface $since, CarbonInterface $until): array
    {
        return LogEntry::whereBetween('created_at', [$since, $until])->where('severity', '>=', 2)
            // not the log's notes about attention (what is shared, searched, bet on), nor official warnings: those are
            // reported as their own kind, from the warnings themselves (the first real episode said Philadelphia's twice)
            ->whereNotIn('category', ['markets_up', 'markets_down', 'weather', 'odds', 'attention', 'warning', 'official', 'claim', 'kite', 'aircraft'])
            ->orderByDesc('severity')->get()
            ->reject(fn ($e) => preg_match('/\b(aggregators?|widely shared|trending|being shared|searches|searching|bettors?|prediction markets?|warns of|warning (is|was) (out|issued))\b/i', $e->headline))
            ->map(fn ($e) => ['kind' => 'log', 'rank' => $e->severity >= 3 ? 1 : 6, 'key' => "log:{$e->id}", 'text' => Say::sentence($e->headline),
                'time' => $e->created_at->getTimestamp(), 'category' => $e->category])->all();
    }

    /** Markets that moved more than their threshold over the hour; stock indexes only while their exchange is open. */
    public static function markets(CarbonInterface $until): array
    {
        $out = [];
        $order = 0;
        foreach (config('shows.shows.hourly.moves', []) as $sym => $limit) {
            $order++;
            [$name, $unit, $round, $exchange] = self::MARKETS[$sym] ?? [$sym, '', 2, null];
            if ($exchange && ! MarketTalk::isOpen($exchange, $until)) {
                continue;
            }
            $now = Metric::where('name', "price:{$sym}")->where('observed_at', '<=', $until)->where('observed_at', '>=', $until->copy()->subMinutes(75))
                ->orderByDesc('observed_at')->first();
            if (! $now) {
                continue;
            }
            $then = Metric::where('name', "price:{$sym}")->where('observed_at', '<=', $now->observed_at->copy()->subMinutes(45))
                ->where('observed_at', '>=', $now->observed_at->copy()->subMinutes(100))->orderByDesc('observed_at')->first();
            if (! $then || $then->value <= 0) {
                continue;
            }
            $pct = ($now->value / $then->value - 1) * 100;
            if (abs($pct) < $limit) {
                continue;
            }
            $price = $round < 0 ? number_format(round($now->value, $round)) : number_format($now->value, $round);
            $out[] = ['kind' => 'market', 'rank' => 5, 'order' => $sym === 'BTC-USD' ? 0 : $order, 'key' => "market:{$sym}:".$until->format('YmdH'),
                'text' => "{$name} is ".($pct < 0 ? 'down' : 'up').' '.Say::num(abs($pct)).' percent'.($sym === 'MXN=X' ? ' against the peso' : '')
                    .' in the hour, to '.$price.($unit ? " {$unit}" : '').'.',
                'time' => $now->observed_at->getTimestamp(),
                'figure' => ['symbol' => $sym, 'name' => $name, 'price' => $now->value, 'change_pct' => round($pct, 2), 'dir' => $pct < 0 ? 'down' : 'up']];
        }

        return $out;
    }

    /** The official warnings active now at Here and the Regulars: key (place:event) => [id, event, level, location_id, expires]. */
    public static function activeWarnings(): array
    {
        $watched = Location::watched()->pluck('id')->all();
        $out = [];
        foreach (Snapshot::get('warnings', 'active')?->data ?? [] as $a) {
            if (! in_array($a['location_id'] ?? null, $watched, true)) {
                continue;
            }
            $event = $a['event_en'] ?? $a['event'] ?? 'warning';
            $key = $a['location_id'].':'.mb_strtolower($event);
            if (! isset($out[$key]) || $a['level'] > $out[$key]['level']) {
                $out[$key] = ['id' => $a['id'], 'event' => $event, 'level' => $a['level'] ?? 1, 'location_id' => $a['location_id'],
                    'expires' => $a['expires'] ?? null, 'starts' => $a['starts'] ?? null];
            }
        }

        return $out;
    }

    /** Warnings issued, upgraded or lifted at Here or a Regular since the last check. */
    public static function warnings(CarbonInterface $since, CarbonInterface $until, ?array $last): array
    {
        $now = self::activeWarnings();
        $places = Location::whereIn('id', array_merge(array_column($now, 'location_id'), array_column($last ?? [], 'location_id')))->get()->keyBy('id');
        $out = [];
        foreach ($now as $k => $w) {
            $loc = $places[$w['location_id']] ?? null;
            $new = $last === null ? ($w['starts'] && Carbon::parse($w['starts'])->between($since, $until)) : (! isset($last[$k]) || $w['level'] > $last[$k]['level']);
            if (! $loc || ! $new) {
                continue;
            }
            $until_ = $w['expires'] ? ' until '.Say::until(Carbon::parse($w['expires']), $until->copy()->tz($loc->timezone ?: 'UTC')) : '';
            $out[] = ['kind' => 'warning', 'rank' => $loc->is_home ? 2 : 6, 'key' => 'warning:'.$w['id'], 'time' => $until->getTimestamp(),
                'text' => ucfirst(Say::a(mb_strtolower($w['event'])))." is out for {$loc->name}{$until_}.", 'pin' => [$loc->latitude, $loc->longitude]];
        }
        foreach ($last ?? [] as $k => $w) {
            $loc = $places[$w['location_id']] ?? null;
            if (isset($now[$k]) || ! $loc) {
                continue;
            }
            $out[] = ['kind' => 'warning', 'rank' => $loc->is_home ? 2 : 6, 'key' => 'warning-end:'.$w['id'], 'time' => $until->getTimestamp(),
                'text' => 'The '.mb_strtolower($w['event'])." for {$loc->name} has ended.", 'pin' => [$loc->latitude, $loc->longitude]];
        }

        return $out;
    }

    /** Earthquakes of the registry's magnitude or more, heard of in the window; one per quake whatever the feeds. */
    public static function quakes(CarbonInterface $since, CarbonInterface $until): array
    {
        $min = (float) config('shows.shows.hourly.quake', 6.0);
        $out = [];
        foreach (Event::where('kind', 'earthquake')->where('magnitude', '>=', $min)->whereBetween('created_at', [$since, $until])
            ->where('occurred_at', '>=', $since->copy()->subHours(3))->orderByDesc('magnitude')->get() as $e) {
            foreach ($out as $o) {
                if (abs($o['at'] - $e->occurred_at->getTimestamp()) < 600 && Geo::km($o['pin'][0], $o['pin'][1], $e->latitude, $e->longitude) < 300) {
                    continue 2;
                }
            }
            $place = trim(preg_replace(['/^M\s*[\d.]+\s*[-–,]\s*/i', '/^\d+\s*km\s+[NSEW]{1,3}\s+of\s+/i'], '', $e->title));
            $out[] = ['kind' => 'quake', 'rank' => 3, 'at' => $e->occurred_at->getTimestamp(), 'time' => $e->occurred_at->getTimestamp(),
                'key' => 'quake:'.round($e->latitude).':'.round($e->longitude).':'.$e->occurred_at->format('YmdH'),
                'text' => 'A magnitude '.Say::num($e->magnitude).' earthquake'.($place !== '' ? " near {$place}" : '').'.', 'pin' => [$e->latitude, $e->longitude]];
        }

        return array_map(fn ($o) => array_diff_key($o, ['at' => 1]), $out);
    }

    /** A geomagnetic storm of G2 or more has begun (NOAA's alert, or the K-index reaching 6). */
    public static function sky(CarbonInterface $since, CarbonInterface $until): array
    {
        $g = 0;
        foreach (Event::where('kind', 'space_alert')->whereBetween('created_at', [$since, $until])->get() as $e) {
            if (str_contains(strtoupper($e->data['type'] ?? ''), 'ALERT') && preg_match('/geomagnetic/i', $e->title) && ($e->data['scale'] ?? 0) >= 2) {
                $g = max($g, (int) $e->data['scale']);
            }
        }
        $kp = Metric::where('name', 'kp_index')->whereBetween('observed_at', [$since->copy()->subHours(3), $until])->orderBy('observed_at')->pluck('value')->all();
        if (count($kp) >= 1 && end($kp) >= 6 && (count($kp) === 1 || $kp[count($kp) - 2] < 6)) {
            $g = max($g, min(5, (int) floor(end($kp)) - 4));
        }
        if ($g < 2) {
            return [];
        }

        return [['kind' => 'sky', 'rank' => 6, 'key' => "sky:G{$g}:".$until->format('Ymd'), 'time' => $until->getTimestamp(),
            'text' => 'A '.self::STORM[$g].' geomagnetic storm has begun.', 'figure' => ['name' => 'Geomagnetic storm', 'level' => "G{$g}"]]];
    }

    /** Our own: a news edition or a show that became ready in the window (the edition and its Rounds said together). */
    public static function own(CarbonInterface $since, CarbonInterface $until): array
    {
        $ready = Broadcast::where('status', 'ready')->whereIn('show', ['news', 'places', 'long-way'])->whereBetween('updated_at', [$since, $until])
            ->orderBy('id')->get();
        $out = [];
        $news = $ready->firstWhere('show', 'news');
        $rounds = $ready->firstWhere('show', 'places');
        if ($news) {
            $out[] = ['kind' => 'own', 'rank' => 7, 'key' => "own:{$news->id}", 'time' => $news->updated_at->getTimestamp(),
                'text' => 'The '.\App\Models\Broadcast::named($news->edition).' edition'.($rounds ? ' and '.config('shows.shows.places.title').' are ready.' : ' is ready.')];
        } elseif ($rounds) {
            $out[] = ['kind' => 'own', 'rank' => 7, 'key' => "own:{$rounds->id}", 'time' => $rounds->updated_at->getTimestamp(),
                'text' => config('shows.shows.places.title').' are ready.'];
        }
        if ($long = $ready->firstWhere('show', 'long-way')) {
            $out[] = ['kind' => 'own', 'rank' => 7, 'key' => "own:{$long->id}", 'time' => $long->updated_at->getTimestamp(),
                'text' => config('shows.shows.long-way.title').' is ready.'];
        }

        return $out;
    }
}
