<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Location;
use App\Models\Metric;
use App\Models\Snapshot;
use App\Models\Summary;
use App\Support\Topics;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Decides what is NOTABLE before anything reaches the LLM.
 *
 * Plain code, no AI: compare each feed against its normal level (thresholds in
 * config/engine.php → signals) and against what earlier reports already said.
 *
 * Each finding has a stable `key` and a `value`. A finding that an earlier report
 * (last 48 h) already contained is dropped, unless its value grew by `step`:
 * "S&P down 2%" is reported once, and again only if it becomes "down 3%".
 */
class SignalDetector
{
    private array $s;

    private array $reported = [];   // key => value already reported

    private array $findings = [];

    private array $stillTrue = [];  // key => finding: already reported, and still true right now

    public function __construct(private CarbonInterface $since)
    {
        $this->s = config('engine.signals');
        foreach (Summary::where('kind', 'situation')->where('created_at', '>=', now()->subHours(48))->get() as $r) {
            foreach ($r->meta['findings'] ?? [] as $f) {
                $this->reported[$f['key']] = max($this->reported[$f['key']] ?? -INF, $f['value'] ?? 0);
            }
        }
    }

    /** @return list<array{key: string, feed: string, level: string, text: string, value: float}> */
    public function detect(): array
    {
        $this->quakes();
        $this->gdacs();
        $this->storms();
        $this->space();
        $this->markets();
        $this->cryptoSentiment();
        $this->weather();
        $this->airQuality();
        $this->militaryAircraft();
        $this->launches();
        $this->outages();
        $this->internetOutages();
        $this->cyber();
        $this->officialWarnings();
        $this->travelAdvisories();
        $this->resurfacedClaims();
        $this->predictionMarkets();   // ATTENTION signals (beliefs/curiosity, not reported facts)
        $this->attentionSpikes();

        usort($this->findings, fn ($a, $b) => ($b['level'] === 'major') <=> ($a['level'] === 'major'));

        return $this->findings;
    }

    /**
     * Findings that were suppressed as already reported but are still true right now
     * (e.g. the S&P is still up >1.5% today), keyed by finding key, with fresh text/values.
     */
    public function stillTrue(): array
    {
        return $this->stillTrue;
    }

    /** Add a finding unless it was already reported (and hasn't grown by $step since). */
    private function add(string $key, string $feed, string $level, string $text, float $value = 0, float $step = INF): void
    {
        if (array_key_exists($key, $this->reported) && abs($value) < abs($this->reported[$key]) + $step) {
            // not news (already reported), but the condition still holds: the report keeps it as "still current"
            $this->stillTrue[$key] ??= compact('key', 'feed', 'level', 'text', 'value');

            return;
        }
        $this->findings[] = compact('key', 'feed', 'level', 'text', 'value');
        $this->reported[$key] = $value;   // no duplicates within one run either
    }

    // --- detectors ------------------------------------------------------------

    private function quakes(): void
    {
        $recent = Event::where('kind', 'earthquake')->where('occurred_at', '>=', $this->since)->get();
        foreach ($recent as $q) {
            if ($q->magnitude >= $this->s['quake_big'] || ($q->data['tsunami'] ?? false)) {
                $this->add("quake:{$q->external_id}", 'earthquakes', $q->magnitude >= 7 ? 'major' : 'notable',
                    $q->title.($q->data['tsunami'] ?? false ? ' (tsunami flag set)' : '').' at '.$q->occurred_at->format('H:i').' UTC', $q->magnitude);
            }
        }
        // M4.5+ near one of your locations
        foreach (Location::watched()->get() as $loc) {
            foreach ($recent->where('magnitude', '>=', 4.5) as $q) {
                $km = $this->distanceKm($loc->latitude, $loc->longitude, $q->latitude, $q->longitude);
                if ($km <= $this->s['quake_near_km']) {
                    $this->add("quake:{$q->external_id}", 'earthquakes', 'notable',
                        sprintf('%s, about %d km from %s', $q->title, $km, $loc->name), $q->magnitude);
                }
            }
        }
        // spike: count in the window vs the 7-day average for a window of the same length
        $hours = max(1, $this->since->diffInMinutes(now()) / 60);
        $count = $recent->count();
        $avg = Event::where('kind', 'earthquake')->where('occurred_at', '>=', now()->subDays(7))->count() / (7 * 24) * $hours;
        if ($avg > 0 && $count >= max(4, $avg * $this->s['quake_spike_factor'])) {
            $this->add('quakespike:'.now()->format('Y-m-d-H'), 'earthquakes', 'notable',
                sprintf('%d M2.5+ quakes in the last %.0f h vs a typical %.1f (%.1f× normal)', $count, $hours, $avg, $count / $avg), $count);
        }
    }

    private function gdacs(): void
    {
        $alerts = Event::where('kind', 'gdacs')->where('severity', '>=', 2)
            ->where('updated_at', '>=', $this->since)->where('occurred_at', '>=', now()->subDays(3))->get();
        foreach ($alerts as $e) {
            if (($e->data['type'] ?? '') === 'DR') {
                continue;   // droughts last for months: not news hour to hour
            }
            $this->add("gdacs:{$e->external_id}", 'disasters', $e->severity >= 3 ? 'major' : 'notable',
                ucfirst($e->data['alert_level'] ?? '').' alert: '.$e->title, $e->severity, 1);
        }
    }

    private function storms(): void
    {
        $names = ['TD' => 'Tropical depression', 'TS' => 'Tropical storm', 'HU' => 'Hurricane', 'MH' => 'Major hurricane',
            'STD' => 'Subtropical depression', 'STS' => 'Subtropical storm', 'PTC' => 'Potential tropical cyclone'];
        $locations = Location::watched()->get();
        foreach (Snapshot::get('nhc_storms', 'active')?->data ?? [] as $s) {
            $class = $s['classification'] ?? '?';
            // how close is it to the nearest of your locations?
            $near = $locations->map(fn ($l) => [$l->name, $this->distanceKm($l->latitude, $l->longitude,
                $s['latitudeNumeric'] ?? null, $s['longitudeNumeric'] ?? null)])->sortBy(1)->first();
            $close = $near && $near[1] <= ($this->s['storm_near_km'] ?? 1000);
            $this->add("storm:{$s['id']}:{$class}".($close ? ':near' : ''), 'tropical storms',
                $close || in_array($class, ['HU', 'MH']) ? 'major' : 'notable',
                sprintf('%s %s: %s kt winds, %s mb, moving %s° at %s mph%s', $names[$class] ?? $class, $s['name'] ?? '',
                    $s['intensity'] ?? '?', $s['pressure'] ?? '?', $s['movementDir'] ?? '?', $s['movementSpeed'] ?? '?',
                    $near ? sprintf(', about %d km from %s', $near[1], $near[0]) : ''),
                (float) ($s['intensity'] ?? 0), 15);
        }
    }

    private function space(): void
    {
        $kp = Metric::where('name', 'kp_index')->where('observed_at', '>=', now()->subHours(6))->max('value');
        if ($kp !== null && $kp >= $this->s['kp_storm']) {
            $g = min(5, (int) floor($kp) - 4);
            $this->add('kp:'.now()->toDateString(), 'space weather', $kp >= 7 ? 'major' : 'notable',
                sprintf('Geomagnetic storm: Kp %.1f (G%d). HF radio degraded, aurora possible at lower latitudes', $kp, $g), $kp, 1);
        }
        foreach (Event::where('kind', 'space_alert')->where('severity', '>=', 2)->where('occurred_at', '>=', $this->since)->get() as $a) {
            $this->add("swpc:{$a->id}", 'space weather', $a->severity >= 3 ? 'major' : 'notable', 'NOAA '.$a->title);
        }
    }

    private function markets(): void
    {
        $snap = Snapshot::get('markets', 'quotes');
        if (! $snap) {
            return;
        }
        foreach ($snap->data as $q) {
            if ($q['change_pct'] === null || $q['at'] < now()->subDays(1)->timestamp) {
                continue;   // stale (weekend / holiday): don't re-announce Friday's move
            }
            $day = Carbon::createFromTimestamp($q['at'], $q['exchange_tz'] ?? 'UTC')->toDateString();
            $pct = $q['change_pct'];
            $threshold = match ($q['group']) {
                'Commodities' => $this->s['commodity_move_pct'], 'FX' => $this->s['fx_move_pct'],
                'Crypto' => $this->s['crypto_move_pct'], 'Risk' => INF, default => $this->s['index_move_pct'],
            };
            if (abs($pct) >= $threshold) {
                $this->add("market:{$q['symbol']}:{$day}", 'markets', abs($pct) >= $threshold * 2 ? 'major' : 'notable',
                    sprintf('%s %s %.2f%% today to %s', $q['name'], $pct > 0 ? 'up' : 'down', abs($pct), $this->num($q['price'])), $pct, 1);
            }
            if ($q['symbol'] === '^VIX' && $q['price'] >= $this->s['vix_level']) {
                $this->add("vix:{$day}", 'markets', $q['price'] >= 40 ? 'major' : 'notable',
                    sprintf('VIX fear gauge at %.1f (elevated; 30+ signals market stress)', $q['price']), $q['price'], 5);
            }
        }
        // Bitcoin move since the previous report
        $btc = collect($snap->data)->firstWhere('symbol', 'BTC-USD');
        $then = Metric::where('name', 'price:BTC-USD')->where('observed_at', '<=', $this->since)->orderByDesc('observed_at')->value('value');
        if ($btc && $then) {
            $chg = ($btc['price'] / $then - 1) * 100;
            if (abs($chg) >= $this->s['crypto_hour_pct']) {
                $this->add('btcmove:'.now()->format('Y-m-d-H'), 'markets', abs($chg) >= 5 ? 'major' : 'notable',
                    sprintf('Bitcoin moved %+.1f%% since %s UTC, now $%s', $chg, $this->since->format('H:i'), $this->num($btc['price'])), $chg);
            }
        }
    }

    private function cryptoSentiment(): void
    {
        $f = Snapshot::get('fear_greed', 'current')?->data;
        if ($f && $f['yesterday'] !== null && abs($f['value'] - $f['yesterday']) >= 10) {
            $this->add('fng:'.now()->toDateString(), 'markets', 'notable',
                sprintf('Crypto Fear & Greed moved from %d to %d (%s)', $f['yesterday'], $f['value'], $f['label']), $f['value']);
        }
    }

    private function weather(): void
    {
        foreach (Location::watched()->get() as $loc) {
            $w = Snapshot::get('weather', 'loc_'.$loc->id)?->data;
            if (! $w) {
                continue;
            }
            $next = collect($w['hourly'])->take(12);
            $gust = $next->max('gust');
            if ($gust >= $this->s['gust_kt']) {
                $this->add("gust:{$loc->id}:".now()->toDateString(), 'weather', $gust >= 55 ? 'major' : 'notable',
                    sprintf('%s: gusts up to %d kt expected in the next 12 h', $loc->name, $gust), $gust, 10);
            }
            $c = $w['current'];
            if ($c['temp'] >= 40 || $c['temp'] <= -15) {
                $this->add("temp:{$loc->id}:".now()->toDateString(), 'weather', 'notable',
                    sprintf('%s: extreme temperature %d°C', $loc->name, $c['temp']), $c['temp'], 3);
            }
            if (in_array($c['code'], [95, 96, 99])) {
                $this->add("thunder:{$loc->id}:".now()->format('Y-m-d-H'), 'weather', 'notable', "{$loc->name}: thunderstorm now");
            }
            if ($loc->is_home) {
                $kiteable = $next->take(8)->filter(fn ($h) => $h['wind'] >= $this->s['kite_kt'] && $h['gust'] <= 30);
                if ($kiteable->isNotEmpty()) {
                    $from = Carbon::createFromTimestamp($kiteable->first()['t'], $loc->timezone)->format('H:i');
                    $this->add('kite:'.now()->toDateString(), 'kite', 'notable',
                        sprintf('Kite wind at %s: %d–%d kt from about %s local', $loc->name, $kiteable->min('wind'), $kiteable->max('wind'), $from),
                        $kiteable->max('wind'), 6);
                }
            }
        }
    }

    private function airQuality(): void
    {
        foreach (Location::watched()->get() as $loc) {
            $aqi = Snapshot::get('air', 'loc_'.$loc->id)?->data['us_aqi'] ?? null;
            if ($aqi !== null && $aqi >= $this->s['aqi_unhealthy']) {
                $this->add("aqi:{$loc->id}:".now()->toDateString(), 'air quality', $aqi >= 200 ? 'major' : 'notable',
                    sprintf('%s: unhealthy air, US AQI %d', $loc->name, $aqi), $aqi, 50);
            }
        }
    }

    private function militaryAircraft(): void
    {
        $now = Metric::where('name', 'mil_aircraft')->orderByDesc('observed_at')->first();
        $history = Metric::where('name', 'mil_aircraft')->where('observed_at', '>=', now()->subDays(7))
            ->where('observed_at', '<', now()->subHours(2))->pluck('value');
        if (! $now || $history->count() < 24) {
            return;   // need about a day of history before "unusual" means anything
        }
        $avg = $history->avg();
        if ($now->value >= $avg * $this->s['mil_aircraft_factor']) {
            $this->add('mil:'.now()->toDateString(), 'military aviation', 'notable',
                sprintf('%d military aircraft broadcasting on ADS-B vs a 7-day average of %d', $now->value, $avg), $now->value, $avg * 0.25);
        }
    }

    /** Service outages: major/critical anywhere, or anything at the providers half the internet depends on. */
    private function outages(): void
    {
        $backbone = ['AWS', 'Google Cloud', 'Azure', 'Cloudflare'];
        foreach (Event::where('kind', 'outage')->where('data->active', true)->get() as $o) {
            $provider = $o->data['provider'] ?? '';
            if ($o->severity >= 2 || (in_array($provider, $backbone) && $o->severity >= 1)) {
                $this->add("outage:{$o->external_id}", 'service outages', $o->severity >= 3 ? 'major' : 'notable',
                    $o->title.(isset($o->data['status']) ? " ({$o->data['status']})" : ''), $o->severity, 1);
            }
        }
    }

    /** Country-wide internet disruptions seen by active measurement, recent and lasting. */
    private function internetOutages(): void
    {
        $events = Event::where('kind', 'internet_outage')->where('occurred_at', '>=', now()->subHours(3))
            ->where('data->datasource', '!=', 'bgp')->where('data->hours', '>=', 1)->get();
        foreach ($events->groupBy(fn ($e) => $e->data['code']) as $code => $group) {
            $e = $group->sortByDesc('data.hours')->first();
            $this->add("internet:{$code}:".now()->toDateString(), 'internet outages', 'notable',
                sprintf('Internet disruption in %s for %.1f h so far (IODA %s)', $e->data['country'], $e->data['hours'], $e->data['datasource']),
                $e->data['hours'], 6);
        }
    }

    private function cyber(): void
    {
        // judge by when things happened, not when we first stored them (the first poll loads a month of backlog)
        foreach (Event::where('kind', 'kev')->where('created_at', '>=', $this->since)->where('occurred_at', '>=', now()->subDays(2)->startOfDay())->get() as $k) {
            $this->add("kev:{$k->external_id}", 'cybersecurity', 'notable',
                $k->title.($k->data['ransomware'] ? ', used in ransomware campaigns' : '').': '.$k->data['name'], $k->severity);
        }
        $info = Snapshot::get('sans_infocon', 'current')?->data['status'] ?? 'green';
        if (in_array($info, ['yellow', 'orange', 'red'])) {
            $this->add("infocon:{$info}:".now()->toDateString(), 'cybersecurity', $info === 'yellow' ? 'notable' : 'major',
                "SANS Internet Storm Center raised InfoCON to {$info} (significant internet-wide threat)", ['yellow' => 1, 'orange' => 2, 'red' => 3][$info]);
        }
        foreach (Event::where('kind', 'breach')->where('magnitude', '>=', 1_000_000)->where('created_at', '>=', $this->since)
            ->where('occurred_at', '>=', now()->subDays(2))->get() as $b) {
            $this->add("breach:{$b->external_id}", 'cybersecurity', $b->magnitude >= 50_000_000 ? 'major' : 'notable',
                $b->title.' — exposed: '.implode(', ', $b->data['classes'] ?? []), $b->magnitude);
        }
        foreach (Event::where('kind', 'ransomware')->where('data->critical', true)->where('occurred_at', '>=', $this->since)->get() as $r) {
            $this->add("ransom:{$r->external_id}", 'cybersecurity', 'notable',
                sprintf('Ransomware group %s claims an attack on %s (%s%s); unverified claim', $r->data['group'], $r->data['victim'],
                    $r->data['sector'], $r->data['country'] ? ', '.$r->data['country'] : ''));
        }
    }

    /**
     * Official CAP warnings: severe+ at any of our locations (moderate+ at home), any tsunami
     * warning/advisory, and Extreme alerts anywhere in the US.
     */
    private function officialWarnings(): void
    {
        $places = \App\Models\Location::pluck('name', 'id');
        $home = \App\Models\Location::where('is_home', true)->value('id');
        foreach (Snapshot::get('warnings', 'active')?->data ?? [] as $a) {
            $here = $a['location_id'] ? $places[$a['location_id']] ?? null : null;
            $tsunami = str_contains(strtolower($a['source']), 'tsunami');
            $wanted = $tsunami || ($here && $a['level'] >= ($a['location_id'] === $home ? 2 : 3)) || (! $here && $a['level'] >= 4);
            if (! $wanted) {
                continue;
            }
            $until = $a['expires'] ? ' until '.\Illuminate\Support\Carbon::parse($a['expires'])->utc()->format('D H:i').' UTC' : '';
            $this->add('warn:'.md5($a['id']), 'official warnings', $a['level'] >= 4 ? 'major' : 'notable',
                sprintf('%s issued "%s"%s for %s%s (%s)', $a['source'], $a['event_en'] ?? $a['event'],
                    ($a['event_en'] ?? null) ? " ({$a['event']})" : '', $here ? "{$here} — {$a['area']}" : $a['area'], $until,
                    [1 => 'minor', 2 => 'moderate', 3 => 'severe', 4 => 'extreme'][$a['level']] ?? 'unknown'), $a['level']);
        }
    }

    /** Claims back in circulation after 7+ days of silence (from the analyst's claim memory). */
    private function resurfacedClaims(): void
    {
        foreach (Snapshot::get('claims', 'resurfaced')?->data ?? [] as $c) {
            $this->add("claim:{$c['id']}:".substr($c['detected_at'], 0, 10), 'claims', 'notable',
                sprintf('CLAIM resurfaced after %d days of silence (unverified): "%s" — first seen %s, back in %s (%s)',
                    $c['silent_days'], $c['text'], substr($c['first_seen'], 0, 10), $c['kind'] === 'social' ? 'social media' : 'the news',
                    $c['source'] ?? 'unknown source'), $c['silent_days']);
        }
    }

    /** US travel advisory changes: raised to Level 3/4, lowered from 4, or any change for Mexico. */
    private function travelAdvisories(): void
    {
        foreach (Snapshot::get('travel_advisories', 'changes')?->data ?? [] as $c) {
            if ($c['at'] < now()->subDays(2)->toIso8601String()) {
                continue;
            }
            $raised = $c['to'] > $c['from'];
            if (($raised && $c['to'] >= 3) || $c['from'] === 4 || $c['country'] === 'Mexico') {
                $this->add("travel:{$c['country']}:{$c['to']}", 'travel advisories', $c['to'] === 4 && $raised ? 'major' : 'notable',
                    sprintf('US State Dept %s its travel advisory for %s from Level %d to Level %d (%s)',
                        $raised ? 'raised' : 'lowered', $c['country'], $c['from'], $c['to'], $c['label']), $c['to']);
            }
        }
    }

    /** ATTENTION: big swings in prediction-market odds (lower threshold for the reader's topics). */
    private function predictionMarkets(): void
    {
        foreach (Snapshot::get('prediction_markets', 'markets')?->data ?? [] as $m) {
            $swing = $m['change_24h'];
            if ($swing === null) {   // Manifold has no 24 h change: use our own hourly history
                $then = Metric::where('name', "odds:{$m['provider']}:{$m['id']}")->where('observed_at', '<=', now()->subHours(24))
                    ->orderByDesc('observed_at')->value('value');
                $swing = $then !== null ? $m['prob'] - $then : null;
            }
            if ($swing === null) {
                continue;
            }
            $topics = Topics::matches($m['event'].' '.$m['question']);
            // outside the reader's topics: only well-traded markets, and no "will X speak to / meet Y" trivia
            if (! $topics && (($m['provider'] === 'polymarket' && $m['vol24_usd'] < 100_000)
                || preg_match('/\b(speak|talk|call|meet)s? (to|with)\b/i', $m['question']))) {
                continue;
            }
            if (abs($swing) >= ($topics ? 8 : 15)) {
                $this->add("odds:{$m['provider']}:{$m['id']}:".now()->toDateString(), 'prediction markets',
                    abs($swing) >= 30 ? 'major' : 'notable',
                    sprintf('"%s" now at %.0f%% on %s (%+.0f points in 24 h)%s', $m['question'], $m['prob'], ucfirst($m['provider']),
                        $swing, $topics ? ' ★ '.implode(', ', $topics) : ''), $swing, 8);
            }
        }
    }

    /** ATTENTION: what people suddenly look up (Wikipedia spikes) or search for (topics only). */
    private function attentionSpikes(): void
    {
        $w = Snapshot::get('wikipedia', 'top')?->data;
        if ($w && $w['date'] >= now()->subDays(2)->toDateString()) {
            foreach ($w['spikes'] ?? [] as $a) {
                $topics = Topics::matches($a['title']);
                if ($a['ratio'] >= 100 || $topics) {   // outside topics only extreme spikes: celebrity churn is constant
                    $this->add('wiki:'.md5($a['title']).':'.$w['date'], 'wikipedia attention', 'notable',
                        sprintf('Wikipedia article "%s" read %s× more than usual (%s views on %s)%s', $a['title'], $a['ratio'],
                            number_format($a['views']), $w['date'], $topics ? ' ★ '.implode(', ', $topics) : ''), $a['ratio']);
                }
            }
        }
        // Bluesky: a link suddenly shared by many different people (topic matches need fewer)
        $b = Snapshot::get('bluesky', 'trends')?->data;
        if ($b && ($b['baseline_hours'] ?? 0) >= 6) {
            foreach ($b['links_rising'] ?? [] as $l) {
                $topics = Topics::matches(($l['title'] ?? '').' '.$l['key']);
                if (! ($l['title'] ?? null) || $l['authors_1h'] < ($topics ? 25 : 150)) {
                    continue;
                }
                $this->add('bsky:'.md5($l['key']).':'.now()->toDateString(), 'bluesky', 'notable',
                    sprintf('On Bluesky, %d people shared "%s" (%s) in the last hour%s%s', $l['authors_1h'], $l['title'], $l['domain'],
                        $l['ratio'] ? sprintf(', %s× its usual', $l['ratio']) : ', new today', $topics ? ' ★ '.implode(', ', $topics) : ''), $l['authors_1h']);
            }
        }
        foreach (['US' => 'the US', 'MX' => 'Mexico'] as $geo => $where) {
            foreach (Snapshot::get('search_trends', $geo)?->data ?? [] as $t) {
                $topics = $t['sports'] ? [] : Topics::matches($t['query'].' '.($t['news'][0]['title'] ?? ''));
                if ($topics) {
                    $this->add("search:{$geo}:".md5(mb_strtolower($t['query'])).':'.now()->toDateString(), 'search trends', 'notable',
                        sprintf('Rising searches in %s: "%s"%s ★ %s', $where, $t['query'],
                            isset($t['news'][0]) ? ' (linked story: '.$t['news'][0]['title'].')' : '', implode(', ', $topics)), $t['traffic']);
                }
            }
        }
    }

    private function launches(): void
    {
        foreach (Snapshot::get('launches', 'upcoming')?->data ?? [] as $l) {
            $t = Carbon::parse($l['net']);
            if ($t->isFuture() && $t->lte(now()->addHours(3)) && in_array($l['status'], ['Go', 'GO'])) {
                $this->add("launch:{$l['id']}", 'space launches', 'info',
                    sprintf('%s launches at %s UTC from %s', $l['name'], $t->format('H:i'), $l['location'] ?? '?'));
            }
        }
    }

    // --- helpers ----------------------------------------------------------------

    private function distanceKm(float $lat1, float $lon1, ?float $lat2, ?float $lon2): float
    {
        if ($lat2 === null || $lon2 === null) {
            return INF;
        }
        $r = fn ($d) => deg2rad($d);
        $a = sin($r($lat2 - $lat1) / 2) ** 2 + cos($r($lat1)) * cos($r($lat2)) * sin($r($lon2 - $lon1) / 2) ** 2;

        return 6371 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    private function num(float $v): string
    {
        return $v >= 1000 ? number_format($v, 0) : number_format($v, $v >= 10 ? 2 : 4);
    }
}
