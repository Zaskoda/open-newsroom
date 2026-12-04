<?php

namespace App\Support;

use App\Models\Event;
use App\Models\Finding;
use App\Models\Headline;
use App\Models\Location;
use App\Models\Metric;
use App\Models\Point;
use App\Models\Snapshot;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * The data analysts (docs/fable/REPORTING.md §2). Each owns streams and reads them all the time; most of the time there
 * is nothing to say. A FINDING is a reading that is unusual for its own stream (against its own history: outside its
 * usual band, a record in what we keep, a sharp change) or one that crosses an official threshold (a NOAA storm level,
 * a magnitude 6 quake, a GDACS orange alert). A finding says the number, what is normal, how far from normal it is in
 * words, and what it usually means; never a cause. Findings are written from data in code: exact numbers, no model.
 *
 * `php artisan analysts:scan` (every 15 minutes) stores them; the Broadcast tells the ones not yet aired.
 */
class Analysts
{
    /** Who watches what (for the cast page), and the backdrop topic they report from. */
    public const STREAMS = [
        'bruno' => ['label' => 'Earth', 'streams' => ['Earthquakes (USGS, EMSC, SSN)', 'Volcanoes', 'GDACS disaster alerts'], 'topics' => ['science']],
        'noah' => ['label' => 'Sea', 'streams' => ['Waves and sea temperature at your coasts', 'NOAA buoys', 'Hurricanes'], 'topics' => ['sea']],
        'luna' => ['label' => 'Space and sky', 'streams' => ['Kp forecast (NOAA scale)', 'Solar wind', 'Aurora at your places', 'Close asteroids', 'NOAA space alerts'], 'topics' => ['space']],
        'penny' => ['label' => 'Cyber', 'streams' => ['Exploited vulnerabilities (CISA KEV)', 'Ransomware claims'], 'topics' => ['technology']],
        'parker' => ['label' => 'Outages', 'streams' => ['Internet outages', 'Service status', 'Mesh nodes near Here'], 'topics' => ['technology']],
        'tally' => ['label' => 'Supply', 'streams' => ['Ship transits at chokepoints (IMF PortWatch)', 'Fuel prices at your places'], 'topics' => ['shipping']],
        'rusty' => ['label' => 'Air traffic', 'streams' => ['FAA ground stops and delays', 'Military aircraft in the air'], 'topics' => ['transport']],
        'dot' => ['label' => 'Open protocols', 'streams' => ['Polkadot OpenGov decisions', 'Protocol releases'], 'topics' => ['technology']],
    ];

    /** Story words that a kind of finding belongs with (the connections pass, strength 3: "worth watching alongside"). Each
     * starts at a word boundary: "port" must not match "deported", nor "oil" "turmoil". */
    public const LINKS = [
        'bruno' => '/\b(?:earthquake|quake|volcan|erupt|tsunami|landslide)/iu',
        'noah' => '/\b(?:hurricane|cyclone|typhoon|storm|flood|surge|tide|wave|coast)/iu',
        'luna' => '/\b(?:solar|aurora|geomagnetic|asteroid|space weather|satellite)/iu',
        'penny' => '/\b(?:hack|cyber|ransomware|breach|vulnerab|malware|intrusion)/iu',
        'parker' => '/\b(?:outage|blackout|internet|shutdown|disrupt|cable)/iu',
        'tally' => '/\b(?:strait|shipping|tanker|port|oil|fuel|hormuz|red sea|suez|canal|houthi|tariff)/iu',
        'rusty' => '/\b(?:airport|flight|airline|aviation|aircraft|air force|drone)/iu',
        'dot' => '/\b(?:polkadot|parachain|web3 foundation|parity)/iu',
    ];

    /** Run every analyst's checks; store new findings. Returns how many are new. */
    public static function scan(): int
    {
        $new = 0;
        foreach (['bruno', 'noah', 'luna', 'penny', 'parker', 'tally', 'rusty', 'dot'] as $who) {
            try {
                foreach (self::{$who}() as $f) {
                    $row = Finding::firstOrNew(['key' => $f['key']]);
                    $new += $row->exists ? 0 : 1;
                    $row->fill(['analyst' => $who, 'stream' => $f['stream'], 'title' => mb_substr($f['title'], 0, 250), 'text' => $f['text'],
                        'unusual' => $f['unusual'] ?? null, 'score' => round(min(1, max(0, $f['score'])), 3), 'data' => $f['data'] ?? [],
                        'found_at' => $row->found_at ?? now()])->save();
                }
            } catch (\Throwable $e) {
                report($e);   // one analyst's bad stream never stops the others
            }
        }
        Finding::where('found_at', '<', now()->subDays(30))->delete();

        return $new;
    }

    /** Findings for an edition: unaired, recent, most unusual first, at most two per analyst. */
    public static function forEdition(int $maxAnalysts = 4): Collection
    {
        return Finding::whereNull('aired_at')->where('found_at', '>=', now()->subHours(12))->orderByDesc('score')->get()
            ->groupBy('analyst')->map(fn ($g) => $g->take(2)->values())->take($maxAnalysts);
    }

    // --- the analysts ----------------------------------------------------------------------------------------

    /** Bruno Richter: quakes of magnitude 6 and up, unusual quake counts, GDACS orange and red alerts. */
    private static function bruno(): array
    {
        $out = [];
        $days = self::span('earthquake');
        // counts from USGS alone: three agencies report most quakes, so counting all of them counts each quake two or three times
        $month = Event::where('kind', 'earthquake')->where('source_key', 'usgs_quakes')->where('occurred_at', '>=', now()->subDays($days ?: 1))->get(['id', 'magnitude', 'occurred_at']);
        $told = [];   // one finding per quake: agencies (and USGS itself) list one quake more than once, seconds and kilometres apart
        foreach (Event::where('kind', 'earthquake')->where('occurred_at', '>=', now()->subHours(12))->where('magnitude', '>=', 6)->orderByDesc('magnitude')->limit(6)->get() as $e) {
            if (collect($told)->contains(fn ($t) => abs($t->occurred_at->getTimestamp() - $e->occurred_at->getTimestamp()) <= 120
                && self::km((float) $t->latitude, (float) $t->longitude, (float) $e->latitude, (float) $e->longitude) <= 150) || count($told) >= 2) {
                continue;
            }
            $told[] = $e;
            $where = self::quakePlace($e->title);
            $stronger = $month->where('magnitude', '>', $e->magnitude)->count();
            $sixes = $month->where('magnitude', '>=', 6)->count();
            $unusual = $stronger === 0 && $days >= 7 ? "the strongest in {$days} days" : ($e->magnitude >= 7 ? 'a major earthquake' : 'a strong earthquake');
            $out[] = ['key' => "bruno:quake:{$e->id}", 'stream' => 'Earthquakes', 'title' => sprintf('M%.1f earthquake, %s', $e->magnitude, $where),
                'text' => sprintf('A magnitude %.1f earthquake struck %s %s.%s Worldwide, about a dozen quakes of magnitude 6 or more happen in a typical month.',
                    $e->magnitude, $where, self::ago($e->occurred_at), $stronger === 0 && $days >= 7 ? " It is the strongest anywhere in the {$days} days we have records for." : ''),
                'unusual' => $unusual, 'score' => min(1, 0.45 + ($e->magnitude - 6) * 0.3),
                'data' => ['value' => $e->magnitude, 'unit' => 'magnitude', 'place' => $where, 'lat' => (float) $e->latitude, 'lon' => (float) $e->longitude,
                    'names' => self::names($where), 'confidence' => 'measured', 'at' => $e->occurred_at->getTimestamp(), 'url' => $e->url]];
        }
        // more quakes than usual (magnitude 4.5 and up, a day against the month's daily average)
        $day = $month->where('occurred_at', '>=', now()->subDay())->where('magnitude', '>=', 4.5)->count();
        $avg = $days >= 7 ? $month->where('magnitude', '>=', 4.5)->count() / $days : 0;
        if ($avg > 0 && $day >= 12 && $day >= $avg * 1.8) {
            $out[] = ['key' => 'bruno:count:'.now()->toDateString(), 'stream' => 'Earthquake count', 'title' => "{$day} quakes of M4.5+ in a day",
                'text' => sprintf('There were %d earthquakes of magnitude 4.5 or more in the past 24 hours, against a daily average of %d over the past %d days: %s times the usual.', $day, round($avg), $days, round($day / $avg, 1)),
                'unusual' => 'about '.round($day / $avg, 1).' times the usual', 'score' => min(0.8, 0.3 + ($day / $avg - 1.8) * 0.2),
                'data' => ['value' => $day, 'unit' => 'quakes', 'band' => [0, round($avg)], 'confidence' => 'measured', 'names' => []]];
        }
        // new eruptions and new unrest (the Smithsonian's weekly report; listed in this analyst's streams, never read until 2026-11-30)
        foreach (Event::where('kind', 'volcano')->where('severity', '>=', 2)->where('occurred_at', '>=', now()->subDays(3))->orderByDesc('occurred_at')->limit(2)->get() as $e) {
            $name = trim(explode(':', $e->title)[0]);
            $status = strtolower($e->data['status'] ?? 'new activity');
            $out[] = ['key' => "bruno:volcano:{$e->id}", 'stream' => 'Volcanoes', 'title' => "{$name}: {$status}",
                'text' => sprintf('The Smithsonian\'s weekly volcano report lists %s at %s.', $status, $name),
                'unusual' => $status, 'score' => 0.45,
                'data' => ['place' => $name, 'lat' => (float) $e->latitude, 'lon' => (float) $e->longitude, 'names' => self::names($name), 'confidence' => 'official', 'url' => $e->url]];
        }
        foreach (Event::where('kind', 'gdacs')->where('occurred_at', '>=', now()->subHours(12))->get() as $e) {
            $level = $e->data['alert_level'] ?? 'green';
            if (! in_array($level, ['orange', 'red'], true)) {
                continue;
            }
            $out[] = ['key' => "bruno:gdacs:{$e->id}:{$level}", 'stream' => 'Disaster alerts', 'title' => $e->title,
                'text' => sprintf('The UN-backed disaster alert system GDACS has issued a %s alert: %s. A %s alert means a high chance of serious impact on people.', $level, rtrim($e->title, '.'), $level),
                'unusual' => "a GDACS {$level} alert", 'score' => $level === 'red' ? 0.9 : 0.65,
                'data' => ['place' => $e->title, 'lat' => (float) $e->latitude, 'lon' => (float) $e->longitude, 'names' => self::names($e->title), 'confidence' => 'official', 'url' => $e->url]];
        }

        return $out;
    }

    /** Noah Whale: waves and sea temperature at the owner's coasts against their own normal; the buoys; hurricanes. */
    private static function noah(): array
    {
        $out = [];
        foreach (Location::watched()->get() as $loc) {
            // [what, unit said, unit shown, how it's said, the least it must be outside its normal range to be worth saying]
            foreach (['sea_waves' => ['waves', 'metres', 'm', 'the waves are %.1f metres high', 0.3], 'sea_temp' => ['sea temperature', 'degrees', '°C', 'the sea temperature is %.1f degrees', 1.0]] as $name => [$what, $unit, $u, $said, $least]) {
                $m = Series::latest($name, $loc->id);
                if (! $m || $m->observed_at->lt(now()->subHours(6)) || ($z = Series::z($name, $m->value, $loc->id)) === null || abs($z) < 2.2) {
                    continue;
                }
                $b = Series::baseline($name, $loc->id);
                $high = $z > 0;
                // unusual by the statistics is not enough: a steady sea has a narrow normal range, and 1.0 m against
                // 0.7 to 0.8 was called "very far above normal". It must be outside the range by a real amount.
                if (! $b || ($high ? $m->value - $b->p90 : $b->p10 - $m->value) < $least) {
                    continue;
                }
                $out[] = ['key' => "noah:{$name}:{$loc->id}:".now()->toDateString().($high ? ':hi' : ':lo'), 'stream' => ucfirst($what), 'title' => sprintf('%s at %s: %.1f %s', ucfirst($what), $loc->name, $m->value, $u),
                    'text' => sprintf('At the coast near %s, '.$said.'. Normal there is %.1f to %.1f, so this is %s.', $loc->name, $m->value, $b->p10, $b->p90, self::words($z)),
                    'unusual' => self::words($z), 'score' => min(1, 0.35 + (abs($z) - 2.2) * 0.2),
                    'data' => ['value' => round($m->value, 1), 'unit' => $u, 'band' => [round($b->p10, 1), round($b->p90, 1)], 'series' => Series::chart($name, $loc->id, 96)['points'],
                        'place' => $loc->name, 'lat' => $loc->latitude, 'lon' => $loc->longitude, 'names' => [$loc->name], 'confidence' => 'measured']];
            }
        }
        foreach (Point::where('kind', 'buoy')->get() as $p) {
            $name = "buoy:{$p->external_id}:waves";
            $m = Series::latest($name);
            if (! $m || $m->observed_at->lt(now()->subHours(6)) || ($z = Series::z($name, $m->value)) === null || $z < 2.5) {
                continue;
            }
            $b = Series::baseline($name);
            $out[] = ['key' => "noah:buoy:{$p->external_id}:".now()->toDateString(), 'stream' => 'Buoys', 'title' => sprintf('%s: waves %.1f m', $p->name, $m->value),
                'text' => sprintf('The NOAA buoy %s measures waves of %.1f metres, against a normal of %.1f to %.1f: %s.', preg_replace('/^Buoy \S+ · /', '', $p->name), $m->value, $b->p10, $b->p90, self::words($z)),
                'unusual' => self::words($z), 'score' => min(0.9, 0.35 + ($z - 2.5) * 0.2),
                'data' => ['value' => round($m->value, 1), 'unit' => 'm', 'band' => [round($b->p10, 1), round($b->p90, 1)], 'series' => Series::chart($name, null, 96)['points'],
                    'place' => $p->name, 'lat' => (float) $p->latitude, 'lon' => (float) $p->longitude, 'names' => ['Gulf of Mexico'], 'confidence' => 'measured']];
        }
        foreach (Event::where('kind', 'storm')->where('occurred_at', '>=', now()->subHours(12))->where('severity', '>=', 2)->get() as $e) {
            $out[] = ['key' => "noah:storm:{$e->id}", 'stream' => 'Hurricanes', 'title' => $e->title, 'text' => rtrim($e->title, '.').'.', 'unusual' => 'an active hurricane',
                'score' => 0.7, 'data' => ['place' => $e->title, 'lat' => (float) $e->latitude, 'lon' => (float) $e->longitude, 'names' => self::names($e->title), 'confidence' => 'official', 'url' => $e->url]];
        }

        return $out;
    }

    /** Luna Ringtail: the Kp forecast on NOAA's scale, the solar wind, aurora at the owner's places, close asteroids. */
    private static function luna(): array
    {
        $out = [];
        $kp = Metric::where('name', 'kp_index')->where('observed_at', '>=', now()->subHours(3))->where('observed_at', '<=', now()->addDays(3))->orderByDesc('value')->first();
        if ($kp && $kp->value >= 5) {
            $g = min(5, (int) floor($kp->value) - 4);
            $names = [1 => 'minor', 2 => 'moderate', 3 => 'strong', 4 => 'severe', 5 => 'extreme'];
            $out[] = ['key' => "luna:kp:{$g}:".$kp->observed_at->toDateString(), 'stream' => 'Geomagnetic storms', 'title' => "G{$g} storm forecast (Kp ".round($kp->value).')',
                'text' => sprintf('NOAA forecasts the Kp index to reach %d %s, a G%d, %s, geomagnetic storm on its five-step scale. That can bring the aurora further from the poles than usual, and small effects on power grids and satellites.',
                    round($kp->value), self::when($kp->observed_at), $g, $names[$g]),
                'unusual' => "a G{$g} ({$names[$g]}) storm", 'score' => 0.4 + $g * 0.12,
                'data' => ['value' => round($kp->value), 'unit' => 'Kp', 'band' => [0, 4], 'series' => Series::chart('kp_index', null, 96)['points'], 'names' => ['aurora', 'solar'], 'confidence' => 'forecast']];
        }
        $sw = Series::latest('sw_speed');
        // fast means fast: 600 km/s and up, or unusual for its own history AND above its usual range AND at least 500
        // (337 against a usual 290 to 348 was once called fast: unusual by the statistics, ordinary in fact)
        $b = Series::baseline('sw_speed');
        if ($sw && $sw->observed_at->gt(now()->subHours(2)) && ($sw->value >= 600 || ($sw->value >= 500 && (! $b || $sw->value > $b->p90)
            && ($z = Series::z('sw_speed', $sw->value)) !== null && $z >= 2.5))) {
            $out[] = ['key' => 'luna:sw:'.now()->format('Y-m-d-H'), 'stream' => 'Solar wind', 'title' => sprintf('Solar wind %d km/s', $sw->value),
                'text' => sprintf('The solar wind is blowing at %d kilometres a second%s. Fast wind like this often comes before geomagnetic activity.', $sw->value,
                    $b && $b->n >= 24 ? sprintf(', against a usual %d to %d', $b->p10, $b->p90) : ''),
                'unusual' => 'fast', 'score' => min(0.8, 0.35 + ($sw->value - 550) / 600),
                'data' => ['value' => round($sw->value), 'unit' => 'km/s', 'band' => $b && $b->n >= 24 ? [round($b->p10), round($b->p90)] : null, 'series' => Series::chart('sw_speed', null, 48)['points'], 'names' => ['solar'], 'confidence' => 'measured']];
        }
        $aurora = Location::watched()->get()->map(fn ($l) => [$l, Series::latest('aurora', $l->id)])->filter(fn ($x) => $x[1] && $x[1]->observed_at->gt(now()->subHours(3)) && $x[1]->value >= 30)
            ->sortByDesc(fn ($x) => $x[1]->value)->take(3);
        if ($aurora->isNotEmpty()) {
            $list = $aurora->map(fn ($x) => $x[0]->name.' ('.round($x[1]->value).' percent)')->values();
            $out[] = ['key' => 'luna:aurora:'.now()->toDateString().':'.$aurora->first()[0]->id, 'stream' => 'Aurora', 'title' => 'Aurora possible: '.$aurora->map(fn ($x) => $x[0]->name)->implode(', '),
                'text' => 'NOAA\'s aurora model gives a chance of the northern lights overhead at '.($list->count() > 1 ? $list->slice(0, -1)->implode(', ').' and '.$list->last() : $list->first()).', if the sky is dark and clear.',
                'unusual' => 'aurora possible', 'score' => min(0.8, 0.3 + $aurora->first()[1]->value / 150),
                'data' => ['value' => round($aurora->first()[1]->value), 'unit' => '%', 'place' => $aurora->first()[0]->name, 'names' => $aurora->map(fn ($x) => $x[0]->name)->values()->all(), 'confidence' => 'forecast']];
        }
        // NOAA's radio blackout (R) and radiation storm (S) alerts of level 2 and up: listed in her streams, never read until 2026-11-30
        foreach (Event::where('kind', 'space_alert')->where('occurred_at', '>=', now()->subHours(12))->orderByDesc('occurred_at')->get() as $e) {
            if (! preg_match_all('/\b([RS])([2-5])\b/', (string) ($e->data['message'] ?? ''), $m, PREG_SET_ORDER)) {
                continue;
            }
            $top = collect($m)->sortByDesc(fn ($x) => (int) $x[2])->first();
            [$letter, $n] = [$top[1], (int) $top[2]];
            $what = $letter === 'R' ? 'radio blackout' : 'solar radiation storm';
            $names = [2 => 'moderate', 3 => 'strong', 4 => 'severe', 5 => 'extreme'];
            $key = "luna:{$letter}{$n}:".$e->occurred_at->toDateString();
            if (collect($out)->contains('key', $key)) {
                continue;
            }
            $out[] = ['key' => $key, 'stream' => 'NOAA space alerts', 'title' => "{$letter}{$n} {$what}",
                'text' => sprintf('NOAA reports an %s%d, %s, %s %s.%s', $letter, $n, $names[$n], $what, self::ago($e->occurred_at),
                    $letter === 'R' ? ' It can disturb shortwave radio on the sunlit side of Earth for an hour or so.' : ' It mostly matters to satellites, polar flights and astronauts.'),
                'unusual' => "{$names[$n]} {$what}", 'score' => 0.35 + $n * 0.1,
                'data' => ['value' => $n, 'unit' => $letter.' scale', 'names' => ['solar'], 'confidence' => 'official', 'url' => $e->url]];
        }
        foreach (collect(Snapshot::get('jpl', 'small_bodies')?->data['close'] ?? [])->filter(fn ($a) => $a['ld'] < 1 && $a['size_m'] >= 15 && $a['at'] <= now()->addDays(7)->getTimestamp() && $a['at'] >= now()->subDay()->getTimestamp()) as $a) {
            $out[] = ['key' => "luna:asteroid:{$a['name']}", 'stream' => 'Close asteroids', 'title' => sprintf('Asteroid %s: %.1f lunar distances', $a['name'], $a['ld']),
                'text' => sprintf('The asteroid %s, about %d metres across, passes Earth %s at %.1f times the distance to the Moon, closer than the Moon itself. There is no risk of impact.',
                    $a['name'], $a['size_m'], self::when(Carbon::createFromTimestamp($a['at'])), $a['ld']),
                'unusual' => 'closer than the Moon', 'score' => min(0.7, 0.3 + (1 - $a['ld']) * 0.3 + min(0.2, $a['size_m'] / 500)),
                'data' => ['value' => $a['ld'], 'unit' => 'lunar distances', 'names' => ['asteroid'], 'confidence' => 'measured']];
        }

        return $out;
    }

    /** Penny Golin: newly exploited vulnerabilities (CISA KEV) and ransomware claims against their own normal. */
    private static function penny(): array
    {
        $out = [];
        $kev = Event::where('kind', 'kev')->where('occurred_at', '>=', now()->subDay())->get();
        $kevDays = self::span('kev');
        $kevAvg = $kevDays >= 7 ? Event::where('kind', 'kev')->where('occurred_at', '>=', now()->subDays($kevDays))->count() / $kevDays : 0;
        if ($kevAvg > 0 && $kev->count() >= 3 && $kev->count() >= max(2, $kevAvg * 2)) {
            $what = $kev->take(3)->map(fn ($e) => preg_replace('/^Actively exploited: | \(CVE-[\d-]+\)$/', '', $e->title))->implode(', ');
            $out[] = ['key' => 'penny:kev:'.now()->toDateString(), 'stream' => 'Exploited vulnerabilities', 'title' => $kev->count().' newly exploited flaws in a day',
                'text' => sprintf('The US cyber agency CISA added %d flaws to its list of vulnerabilities being exploited right now, in %s. That is %s times its usual daily pace.', $kev->count(), $what, round($kev->count() / max(0.1, $kevAvg), 1)),
                'unusual' => round($kev->count() / max(0.1, $kevAvg), 1).' times the usual', 'score' => min(0.8, 0.35 + $kev->count() * 0.05),
                'data' => ['value' => $kev->count(), 'unit' => 'flaws', 'band' => [0, round($kevAvg, 1)], 'names' => $kev->pluck('title')->all(), 'confidence' => 'official']];
        }
        $day = Event::where('kind', 'ransomware')->where('occurred_at', '>=', now()->subDay())->get();
        $rDays = self::span('ransomware');
        $avg = $rDays >= 7 ? Event::where('kind', 'ransomware')->where('occurred_at', '>=', now()->subDays($rDays))->count() / $rDays : 0;
        if ($avg > 0 && $day->count() >= 30 && $day->count() >= $avg * 1.6) {
            $top = $day->groupBy(fn ($e) => strtok($e->title, ' '))->sortByDesc(fn ($g) => $g->count())->keys()->first();
            $out[] = ['key' => 'penny:ransom:'.now()->toDateString(), 'stream' => 'Ransomware claims', 'title' => $day->count().' ransomware claims in a day',
                'text' => sprintf('Ransomware gangs claimed %d new victims in the past 24 hours, against a daily average of %d over the past %d days. The most active was %s. These are the gangs\' own claims, not confirmed attacks.', $day->count(), round($avg), $rDays, $top),
                'unusual' => round($day->count() / $avg, 1).' times the usual', 'score' => min(0.7, 0.3 + ($day->count() / $avg - 1.6) * 0.3),
                'data' => ['value' => $day->count(), 'unit' => 'claims', 'band' => [0, round($avg)], 'names' => ['ransomware'], 'confidence' => 'claimed']];
        }

        return $out;
    }

    /** Parker Possum: big internet outages, major service outages, the mesh near Here dropping. */
    private static function parker(): array
    {
        $out = [];
        $big = Event::where('kind', 'internet_outage')->where('occurred_at', '>=', now()->subHours(12))
            ->get()->filter(fn ($e) => ($e->data['hours'] ?? 0) >= 6 || $e->severity >= 2)->unique(fn ($e) => $e->title)->take(3);
        if ($big->isNotEmpty()) {
            $where = $big->map(fn ($e) => preg_replace('/^Internet disruption: /', '', $e->title))->values();
            $out[] = ['key' => 'parker:internet:'.now()->toDateString().':'.md5($where->implode(',')), 'stream' => 'Internet outages', 'title' => 'Internet outages: '.$where->implode(', '),
                'text' => 'Measurements show the internet seriously disrupted in '.self::list($where)
                    .($big->first()->data['hours'] ?? null ? sprintf(', the longest for about %d hours.', $big->max(fn ($e) => $e->data['hours'] ?? 0)) : '.'),
                'unusual' => 'a major disruption', 'score' => 0.55,
                'data' => ['names' => $where->all(), 'confidence' => 'measured']];
        }
        foreach (Event::where('kind', 'outage')->where('occurred_at', '>=', now()->subHours(6))->where('severity', '>=', 2)->limit(2)->get() as $e) {
            $out[] = ['key' => "parker:service:{$e->id}", 'stream' => 'Service status', 'title' => $e->title,
                'text' => rtrim($e->title, '.').', according to its own status page.', 'unusual' => 'a major outage', 'score' => 0.5,
                'data' => ['names' => self::names($e->title), 'confidence' => 'official', 'url' => $e->url]];
        }
        $here = Location::where('is_home', true)->first();
        foreach (['mesh_active:meshtastic' => 'Meshtastic', 'mesh_active:meshcore' => 'MeshCore'] as $name => $label) {
            $m = $here ? Series::latest($name, $here->id) : null;
            if ($m && $m->observed_at->gt(now()->subHours(6)) && ($z = Series::z($name, $m->value, $here->id)) !== null && $z <= -2.5) {
                $b = Series::baseline($name, $here->id);
                $out[] = ['key' => "parker:mesh:{$name}:".now()->toDateString(), 'stream' => 'Mesh nodes', 'title' => "{$label} nodes near {$here->name}: ".round($m->value),
                    'text' => sprintf('Only %d %s mesh nodes are active near %s, against a usual %d to %d.', $m->value, $label, $here->name, $b->p10, $b->p90),
                    'unusual' => self::words($z), 'score' => 0.35,
                    'data' => ['value' => round($m->value), 'unit' => 'nodes', 'band' => [round($b->p10), round($b->p90)], 'series' => Series::chart($name, $here->id, 96)['points'], 'place' => $here->name, 'names' => [$here->name], 'confidence' => 'measured']];
            }
        }

        return $out;
    }

    /** Tally Tapir: ship transits at the chokepoints against their own normal; fuel prices at the owner's places. */
    private static function tally(): array
    {
        $out = [];
        foreach (Point::where('kind', 'chokepoint')->get() as $p) {
            $name = "transits:{$p->external_id}";
            $m = Series::latest($name);
            if (! $m || $m->observed_at->lt(now()->subDays(6)) || ($z = Series::z($name, $m->value)) === null) {
                continue;
            }
            $b = Series::baseline($name);
            // a real range (not a strait that sees one ship a day), and a drop: busier than usual is rarely news
            if ($b->p90 < 8 || abs($m->value - $b->mean) < 4 || ! ($z <= -2.2 || $z >= 3.5)) {
                continue;
            }
            $min = Metric::where('name', $name)->where('observed_at', '<', $m->observed_at)->min('value');
            $record = $z < 0 && $min !== null && $m->value < $min;
            $out[] = ['key' => "tally:transits:{$p->external_id}:".$m->observed_at->toDateString(), 'stream' => 'Ship transits', 'title' => sprintf('%s: %d %s in a day', $p->name, $m->value, $m->value == 1 ? 'ship' : 'ships'),
                'text' => sprintf('Ship traffic through the %s: %d ships on %s, against a usual %d to %d a day%s. The IMF\'s PortWatch counts these from ship positions; the latest day can be revised.',
                    $p->name, $m->value, $m->observed_at->format('l'), $b->p10, $b->p90, $record ? ', the lowest in the 45 days we keep' : ''),
                'unusual' => $record ? 'the lowest in 45 days' : self::words($z), 'score' => min(1, 0.4 + (abs($z) - 2.2) * 0.2 + ($record ? 0.15 : 0)),
                'data' => ['value' => round($m->value), 'unit' => 'ships', 'band' => [round($b->p10), round($b->p90)], 'series' => Series::chart($name, null, 24 * 30)['points'],
                    'place' => $p->name, 'lat' => (float) $p->latitude, 'lon' => (float) $p->longitude, 'names' => self::names($p->name), 'confidence' => 'preliminary']];
        }
        foreach (Location::watched()->get() as $loc) {
            $now = Series::latest('fuel:regular', $loc->id);
            $then = $now ? Metric::where('name', 'fuel:regular')->where('location_id', $loc->id)->where('observed_at', '<=', $now->observed_at->copy()->subDays(6))->latest('observed_at')->first() : null;
            if (! $now || ! $then || $then->value <= 0) {
                continue;
            }
            $pct = ($now->value - $then->value) / $then->value * 100;
            if (abs($pct) >= 4) {
                $out[] = ['key' => "tally:fuel:{$loc->id}:".$now->observed_at->toDateString(), 'stream' => 'Fuel prices', 'title' => sprintf('Fuel near %s %s %d%%', $loc->name, $pct > 0 ? 'up' : 'down', abs($pct)),
                    'text' => sprintf('Regular fuel near %s is %.2f pesos a litre, %s %d percent in a week.', $loc->name, $now->value, $pct > 0 ? 'up' : 'down', abs(round($pct))),
                    'unusual' => sprintf('%s %d%% in a week', $pct > 0 ? 'up' : 'down', abs(round($pct))), 'score' => min(0.7, 0.3 + abs($pct) / 25),
                    'data' => ['value' => round($now->value, 2), 'unit' => 'MXN/L', 'series' => Series::chart('fuel:regular', $loc->id, 24 * 30)['points'], 'place' => $loc->name, 'names' => [$loc->name, 'fuel'], 'confidence' => 'official']];
            }
        }

        return $out;
    }

    /** Rusty Radar: ground stops at US airports; military aircraft in the air against their own normal. */
    private static function rusty(): array
    {
        $out = [];
        $stops = collect(Snapshot::get('faa', 'current')?->data['delays'] ?? [])->filter(fn ($d) => preg_match('/ground stop|ground delay/i', $d['type']))->unique('airport');
        if ($stops->count() >= 2) {
            $list = $stops->take(5)->map(fn ($d) => $d['airport'].(mb_strlen($d['reason']) <= 30 && ! preg_match('/[!\/\d]{3,}/', $d['reason']) && $d['reason'] ? ' ('.strtolower($d['reason']).')' : ''))->values();
            $out[] = ['key' => 'rusty:stops:'.now()->format('Y-m-d-H'), 'stream' => 'Ground stops', 'title' => $stops->count().' US airports holding flights',
                'text' => sprintf('The FAA has flights held or delayed on the ground at %d US airports: %s.', $stops->count(), $list->implode(', ')),
                'unusual' => 'several airports at once', 'score' => min(0.75, 0.3 + $stops->count() * 0.08),
                'data' => ['value' => $stops->count(), 'unit' => 'airports', 'names' => $stops->pluck('airport')->all(), 'confidence' => 'official']];
        }
        $m = Series::latest('mil_aircraft');
        if ($m && $m->observed_at->gt(now()->subHours(2)) && ($z = Series::z('mil_aircraft', $m->value)) !== null && $z >= 2.5) {
            $b = Series::baseline('mil_aircraft');
            $out[] = ['key' => 'rusty:mil:'.now()->format('Y-m-d-H'), 'stream' => 'Military aircraft', 'title' => sprintf('%d military aircraft tracked', $m->value),
                'text' => sprintf('%d military aircraft are broadcasting their position right now, against a usual %d to %d at this hour. Most military flights never broadcast, so this counts only the visible ones.', $m->value, $b->p10, $b->p90),
                'unusual' => self::words($z), 'score' => min(0.7, 0.3 + ($z - 2.5) * 0.15),
                'data' => ['value' => round($m->value), 'unit' => 'aircraft', 'band' => [round($b->p10), round($b->p90)], 'series' => Series::chart('mil_aircraft', null, 48)['points'], 'names' => ['military'], 'confidence' => 'measured']];
        }

        return $out;
    }

    /** Dot Parachain: Polkadot governance decisions and protocol releases (what was decided and shipped, never prices). */
    private static function dot(): array
    {
        $out = [];
        $decided = Headline::where('source_key', 'polkadot_referenda')->where('published_at', '>=', now()->subHours(12))
            ->where(fn ($q) => $q->where('title', 'like', '%(Executed)%')->orWhere('title', 'like', '%(Rejected)%')->orWhere('title', 'like', '%(Approved)%')->orWhere('title', 'like', '%(TimedOut)%'))
            ->orderByDesc('published_at')->limit(3)->get();
        foreach ($decided as $h) {
            $out[] = ['key' => "dot:ref:{$h->external_id}", 'stream' => 'Polkadot OpenGov', 'title' => preg_replace('/^Polkadot referendum /', 'Referendum ', $h->title),
                'text' => preg_replace_callback('/^Polkadot referendum #(\d+): (.*) \((\w+)\)$/u', fn ($m) => "Polkadot's on-chain vote, referendum {$m[1]}, ".strtolower($m[3] === 'TimedOut' ? 'timed out' : $m[3]).": {$m[2]}.", $h->title),
                'unusual' => 'a decision', 'score' => 0.35, 'data' => ['names' => ['Polkadot'], 'confidence' => 'official', 'url' => $h->url]];
        }
        foreach (Headline::whereIn('source_key', ['rss_polkadot_sdk'])->where('published_at', '>=', now()->subHours(12))->where('title', 'not like', '%-rc%')->limit(1)->get() as $h) {
            $out[] = ['key' => "dot:release:{$h->id}", 'stream' => 'Protocol releases', 'title' => $h->title, 'text' => 'A new Polkadot SDK release is out: '.rtrim($h->title, '.').'.',
                'unusual' => 'a release', 'score' => 0.25, 'data' => ['names' => ['Polkadot'], 'confidence' => 'official', 'url' => $h->url]];
        }

        return $out;
    }

    /** Days of an event kind we actually hold (up to 30): rates and "the most in N days" are only over what we have. */
    private static function span(string $kind): int
    {
        // from when WE started collecting (a feed's first answer can carry old items, scattered: they'd fake a low average)
        $first = Event::where('kind', $kind)->min('created_at');

        return $first ? (int) min(30, max(1, Carbon::parse($first)->diffInDays(now()))) : 0;
    }

    private static function list(Collection $names): string
    {
        $sep = $names->contains(fn ($n) => str_contains($n, ' and ')) ? '; ' : ', ';

        return $names->count() > 1 ? $names->slice(0, -1)->implode($sep).($sep === '; ' ? '; and ' : ' and ').$names->last() : (string) $names->first();
    }

    // --- words ---------------------------------------------------------------------------------------------

    /** How unusual, as a person would say it. */
    public static function words(float $z): string
    {
        $a = abs($z);
        $dir = $z > 0 ? 'above' : 'below';

        return $a >= 4 ? "far {$dir} anything usual" : ($a >= 3 ? "very far {$dir} normal" : "well {$dir} normal");
    }

    /** Great-circle distance in km. */
    private static function km(float $la1, float $lo1, float $la2, float $lo2): float
    {
        $r = M_PI / 180;
        $a = sin(($la2 - $la1) * $r / 2) ** 2 + cos($la1 * $r) * cos($la2 * $r) * sin(($lo2 - $lo1) * $r / 2) ** 2;

        return 12742 * asin(min(1, sqrt($a)));
    }

    private static function ago(\Carbon\CarbonInterface $t): string
    {
        $h = (int) round($t->diffInMinutes(now()) / 60);

        return $h < 1 ? 'within the last hour' : ($h === 1 ? 'an hour ago' : "{$h} hours ago");
    }

    private static function when(Carbon $t): string
    {
        $tz = \App\Support\Home::tz();
        $l = $t->copy()->tz($tz);

        return $l->isToday() ? 'today' : ($l->isTomorrow() ? 'tomorrow' : 'on '.$l->format('l'));
    }

    /** "M 6.2 - 45 km SW of Ishigaki, Japan" → "45 kilometres southwest of Ishigaki, Japan". */
    private static function quakePlace(string $title): string
    {
        $t = preg_replace('/^M\s?[\d.]+\s*[-–]\s*/u', '', $title);
        $t = preg_replace_callback('/(\d+) km (N|NE|E|SE|S|SW|W|NW|NNE|ENE|ESE|SSE|SSW|WSW|WNW|NNW) of/u', fn ($m) => $m[1].' kilometres '.strtolower(strtr($m[2], ['NNE' => 'N', 'ENE' => 'E', 'ESE' => 'E', 'SSE' => 'S', 'SSW' => 'S', 'WSW' => 'W', 'WNW' => 'W', 'NNW' => 'N'])).' of', $t);

        return strtr(trim($t), [' n of' => ' north of', ' s of' => ' south of', ' e of' => ' east of', ' w of' => ' west of', ' ne of' => ' northeast of', ' nw of' => ' northwest of', ' se of' => ' southeast of', ' sw of' => ' southwest of']);
    }

    /** Names in a place or title worth matching against stories (countries, regions, straits). */
    private static function names(string $text): array
    {
        $words = preg_split('/[,·()\-–:]+/u', $text);

        return collect($words)->map(fn ($w) => trim(preg_replace('/^(the|strait of|\d+ kilometres \w+ of)\s+/iu', '', trim($w))))
            ->filter(fn ($w) => mb_strlen($w) >= 4 && preg_match('/^\p{Lu}/u', $w))->values()->all();
    }
}
