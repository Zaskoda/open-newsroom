<?php

namespace App\Feeds;

use App\Models\Location;
use App\Models\PlaceEvent;
use App\Models\Snapshot;
use App\Support\Profiles;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Colour from the travel guide: for each big place, what Wikivoyage's page says under "Events" or "Festivals" (or
 * "Do" when it has neither), a few sentences of plain text through the MediaWiki API (TextExtracts), once a week.
 * Kept as `Snapshot(place_guide, loc_{id})` and shown as A TRAVEL GUIDE'S DESCRIPTION, never as news. The guide's
 * event listings that name a month ("ABC Kite Festival. March.") also become `place_events` (source wikivoyage).
 *
 * Big places: active, of a kind in `places.guide.kinds` (cities, hubs), not ski areas (their guide pages are about
 * runs and lifts). A profile may name the page (`wikivoyage`: "Austin (Texas)") or turn it off (false).
 * One request a place; a few places a run; tolerant of missing pages and disambiguations.
 */
class Wikivoyage extends Fetcher
{
    private const MONTHS = ['january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'october', 'november', 'december'];

    public function fetch(): int
    {
        $c = config('engine.places.guide');
        $state = Snapshot::get($this->key, 'state')?->data ?? [];
        $due = self::places()->filter(fn ($l) => ($state[$l->id] ?? 0) <= now()->getTimestamp() - $c['every_days'] * 86400)
            ->sortBy(fn ($l) => $state[$l->id] ?? 0)->take($c['per_run']);
        $n = 0;
        $errors = [];
        foreach ($due as $loc) {
            $state[$loc->id] = now()->getTimestamp();
            try {
                $n += $this->place($loc, (int) $c['sentences']);
            } catch (Throwable $e) {
                $errors[] = $loc->name.': '.Str::limit($e->getMessage(), 120);
            }
        }
        Snapshot::put($this->key, 'state', $state);
        if ($errors && count($errors) === $due->count()) {
            throw new RuntimeException(implode('; ', $errors));
        }

        return $n;
    }

    /** The places that get a guide: big ones (see above). */
    public static function places(): Collection
    {
        return Location::ordered()->get()->filter(function ($l) {
            $p = Profiles::for($l);
            if (array_key_exists('wikivoyage', $p)) {
                return (bool) $p['wikivoyage'];
            }

            return in_array($l->kind ?? 'city', config('engine.places.guide.kinds', ['city', 'hub']), true) && ! in_array('snow', $p['sports'], true);
        })->values();
    }

    private function place(Location $loc, int $sentences): int
    {
        $title = is_string($t = Profiles::for($loc)['wikivoyage'] ?? null) ? $t : $loc->name;
        $page = $this->get('https://en.wikivoyage.org/w/api.php', ['action' => 'query', 'prop' => 'extracts', 'explaintext' => 1,
            'exsectionformat' => 'wiki', 'redirects' => 1, 'format' => 'json', 'formatversion' => 2, 'titles' => $title])->json('query.pages.0') ?? [];
        $text = (string) ($page['extract'] ?? '');
        $found = ! ($page['missing'] ?? false) && mb_strlen($text) > 1500 && ! preg_match('/may refer to:/i', mb_substr($text, 0, 400))
            ? self::section($text, $sentences) : null;
        Snapshot::put($this->key, 'loc_'.$loc->id, $found ? $found + ['title' => $page['title'],
            'url' => 'https://en.wikivoyage.org/wiki/'.str_replace(' ', '_', $page['title']), 'label' => 'From the Wikivoyage travel guide'] : []);
        $events = $found ? array_slice($found['listings'], 0, 12) : [];
        DB::transaction(function () use ($loc, $events, $found) {
            PlaceEvent::where('location_id', $loc->id)->where('source', 'wikivoyage')->delete();
            foreach ($events as $e) {
                PlaceEvent::create(['location_id' => $loc->id, 'source' => 'wikivoyage', 'name' => $e['name'], 'month' => $e['month'],
                    'url' => 'https://en.wikivoyage.org/wiki/'.str_replace(' ', '_', $found['title'] ?? ''), 'data' => ['how' => 'guide', 'note' => $e['note']]]);
            }
        });

        return $found ? 1 : 0;
    }

    /**
     * The guide's events, from a plain-text extract: the section "Events", "Festivals" or "Festivals and events" (at
     * any level), else "Do". Returns ['heading', 'text' => its first prose (at most $sentences sentences, 450
     * characters), 'listings' => [[name, month, note]]] or null. Listings are the lines the extract indents ("Name.
     * Month. What it is."); prose is the rest.
     */
    public static function section(string $extract, int $sentences = 3): ?array
    {
        if (! preg_match_all('/^(={2,4})\s*(.+?)\s*\1\s*$/m', $extract, $hs, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
            return null;
        }
        $pick = null;
        foreach (['/^(events|festivals|festivals and events|events and festivals)$/i', '/^do$/i'] as $want) {
            foreach ($hs as $i => $h) {
                if (preg_match($want, trim($h[2][0]))) {
                    $pick = $i;
                    break 2;
                }
            }
        }
        if ($pick === null) {
            return null;
        }
        $level = strlen($hs[$pick][1][0]);
        $from = $hs[$pick][0][1] + strlen($hs[$pick][0][0]);
        $to = strlen($extract);
        foreach (array_slice($hs, $pick + 1) as $h) {
            if (strlen($h[1][0]) <= $level) {   // the next heading at the same level or above ends the section
                $to = $h[0][1];
                break;
            }
        }
        $body = substr($extract, $from, $to - $from);
        $prose = [];
        $listings = [];
        foreach (preg_split('/\R/', $body) as $line) {
            if (trim($line) === '' || preg_match('/^=+/', trim($line))) {
                continue;
            }
            if (preg_match('/^\s/', $line)) {   // a listing: "Name. Month. What it is."
                $parts = preg_split('/\.\s+/', trim($line), 3);
                $month = array_search(mb_strtolower(trim($parts[1] ?? '', '. ')), self::MONTHS, true);
                if ($month !== false && mb_strlen($parts[0]) <= 90) {
                    $listings[] = ['name' => trim($parts[0]), 'month' => $month + 1, 'note' => Str::limit(trim($parts[2] ?? ''), 200)];
                }

                continue;
            }
            $prose[] = trim($line);
        }
        $text = trim(preg_replace('/\s+/', ' ', implode(' ', $prose)));
        preg_match_all('/[^.!?]+[.!?]+/u', $text, $m);
        $text = trim(implode(' ', array_slice(array_map('trim', $m[0] ?: [$text]), 0, $sentences)));
        if ($text === '' && $listings) {   // no prose: the listings themselves, "Lunar New Year Festival (February), …"
            $text = implode(', ', array_map(fn ($l) => $l['name'].' ('.ucfirst(self::MONTHS[$l['month'] - 1]).')', array_slice($listings, 0, 5))).'.';
        }

        return $text === '' ? null : ['heading' => trim($hs[$pick][2][0]), 'text' => Str::limit($text, 450), 'listings' => $listings];
    }
}
