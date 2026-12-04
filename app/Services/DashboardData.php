<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Headline;
use App\Models\Location;
use App\Models\LogEntry;
use App\Models\Metric;
use App\Models\Snapshot;
use App\Models\Source;
use App\Models\Summary;

/**
 * Everything the pages show, one method per widget. Controllers pass these to
 * Inertia as closures, so a widget refreshing itself (usePoll with `only`)
 * only runs its own query.
 */
class DashboardData
{
    /** The planet's vitals with the coral reading's reef named as the source says now (a reading from before has none). */
    private static function withReef(?array $v): ?array
    {
        if (isset($v['coral'])) {
            $v['coral']['reef'] = \App\Feeds\PlanetVitals::reef();
        }

        return $v;
    }

    /** A source's short name for credits ("BBC"): its definition's `short`, if it has one. */
    private static function short(string $key): ?string
    {
        return \App\Support\Sources::get($key)['short'] ?? null;
    }

    /** Google News searches: their items keep the outlet in `summary` (definition `outlet_in_summary`), and the outlet is what we name. */
    private static function outletInSummary(string $key): bool
    {
        return ! empty(\App\Support\Sources::get($key)['outlet_in_summary']);
    }

    /** Source keys in a category: news (world headlines), local (home's local news), web (Slashdot, Fark, …), aggregator (Upstract). */
    public static function sourcesIn(string $category): array
    {
        return array_keys(array_filter(\App\Support\Sources::all(), fn ($s) => $s['category'] === $category));
    }

    public static function localSources(): array
    {
        return self::sourcesIn('local');
    }

    public function locations(): array
    {
        $hubs = Location::pluck('name', 'id');

        return Location::ordered()->get()->map(function (Location $l) use ($hubs) {
            $w = Snapshot::get('weather', 'loc_'.$l->id)?->data;
            $air = Snapshot::get('air', 'loc_'.$l->id)?->data;

            return [
                'id' => $l->id, 'name' => $l->name, 'region' => $l->region, 'country' => $l->country,
                'lat' => $l->latitude, 'lon' => $l->longitude, 'timezone' => $l->timezone, 'is_home' => $l->is_home,
                'layer' => $l->layer, 'kind' => $l->kind, 'hub' => $l->hub_id ? ['id' => $l->hub_id, 'name' => $hubs[$l->hub_id] ?? null] : null,
                'clock' => self::clock($l->timezone),
                'weather' => $w ? ['current' => $w['current'], 'today' => $w['daily'][0] ?? null] : null,
                'air' => $air ? ['aqi' => $air['us_aqi'] ?? null, 'pm25' => $air['pm2_5'] ?? null, 'uv' => $air['uv_index'] ?? null] : null,
                'webcams' => $l->webcams ?? [],
            ];
        })->all();
    }

    /** Full forecast for one location (detail page). */
    public function forecast(int $locationId): ?array
    {
        return Snapshot::get('weather', 'loc_'.$locationId)?->data;
    }

    /**
     * Latest headlines. With $perSource, take the newest few from EACH feed first,
     * so one prolific feed doesn't crowd out the others.
     */
    public function headlines(int $limit = 12, ?int $perSource = null, string $category = 'news'): array
    {
        $query = Headline::orderByDesc('published_at')->whereIn('source_key', self::sourcesIn($category));
        $rows = $perSource
            ? $query->where('published_at', '>=', now()->subDay())->limit(400)->get()
                ->groupBy('source_key')->flatMap(fn ($g) => $g->take($perSource))
                ->sortByDesc('published_at')->take($limit)->values()
            : $query->limit($limit)->get();

        return $rows->map(fn ($h) => [
            'id' => $h->id, 'title' => $h->englishTitle(), 'summary' => $h->summary, 'url' => $h->url,
            'original' => $h->title_en ? $h->title : null, 'language' => $h->language,
            'translating' => $h->language !== 'en' && ! $h->title_en,
            'source' => (self::outletInSummary($h->source_key) && $h->summary) ? $h->summary : (self::short($h->source_key) ?? $h->source_key),
            'at' => $h->published_at->toIso8601String(),
        ])->all();
    }

    /** Local news for home (translated to English where needed). */
    public function localNews(int $limit = 15): array
    {
        return $this->headlines($limit, 6, 'local');
    }

    /** Significant events, most severe and recent first. */
    public function hazards(int $hours = 24, int $minSeverity = 1, int $limit = 15): array
    {
        return Event::whereIn('kind', ['earthquake', 'gdacs', 'storm'])
            ->where('occurred_at', '>=', now()->subHours($hours))
            ->where('severity', '>=', $minSeverity)
            ->orderByDesc('severity')->orderByDesc('occurred_at')->limit($limit)->get()
            ->map(fn ($e) => $this->event($e))->all();
    }

    /** Everything worth a dot on the globe. */
    /**
     * What's around a place (its dossier), nearest and most unusual first: watches, the ground (quakes, volcanoes),
     * the sea (if it has one), the air with its cause, storms and fires, thunderstorm energy, rivers, and the map
     * features within reach. Sections with nothing in them are left out, so a quiet place stays short.
     */
    public function around(Location $loc, bool $map = true): array
    {
        $p = \App\Support\Profiles::for($loc);
        $ev = fn (float $km, array $kinds, int $hours, int $n) => \App\Support\Geo::events($loc->latitude, $loc->longitude, $km, $hours, $kinds)->take($n)
            ->map(fn ($e) => ['title' => $e->title, 'km' => round($e->km), 'dir' => $e->dir, 'at' => $e->occurred_at->getTimestamp(), 'url' => $e->url,
                'mag' => $e->magnitude, 'kind' => $e->kind, 'severity' => $e->severity, 'detail' => $e->data['summary'] ?? ($e->data['depth_km'] ?? null ? round($e->data['depth_km']).' km deep' : null)])->values()->all();
        $latest = fn (string $name) => ($m = \App\Support\Series::latest($name, $loc->id)) && $m->observed_at->gt(now()->subHours(6))
            ? ['v' => round($m->value, 2), 'z' => ($z = \App\Support\Series::z($name, $m->value, $loc->id)) === null ? null : round($z, 1),
                'band' => ($b = \App\Support\Series::baseline($name, $loc->id)) && $b->n >= 24 ? [round($b->p10, 1), round($b->p90, 1)] : null] : null;
        $out = ['profile' => $p];
        $out['ground'] = array_merge($ev($p['quake_km'], ['earthquake'], 72, 6), $ev(600, ['volcano'], 24 * 8, 3));
        $out['nature'] = array_merge($ev(500, ['eonet'], 72, 4), $ev(150, ['fire'], 72, 4));
        if ($p['sea']) {
            $snap = Snapshot::get('marine', 'loc_'.$loc->id)?->data;
            $buoy = \App\Support\Geo::points($p['sea']['lat'], $p['sea']['lon'], 1200, ['buoy'])->first();
            $out['sea'] = ['name' => $p['sea']['name'], 'now' => $snap['current'] ?? null,
                'next' => collect($snap['hourly'] ?? [])->filter(fn ($h) => $h['t'] >= now()->getTimestamp())->take(24)->values()->all(),
                'waves' => $latest('sea_waves'), 'temp' => $latest('sea_temp'),
                'buoy' => $buoy ? ['name' => $buoy->name, 'km' => round($buoy->km), 'summary' => $buoy->data['summary'] ?? null, 'url' => $buoy->data['url'] ?? null] : null];
        }
        $aqi = $latest('us_aqi');
        if ($aqi) {
            $dust = $latest('dust')['v'] ?? 0;
            $fire = \App\Support\Geo::events($loc->latitude, $loc->longitude, 300, 72, ['fire'])->first();
            $out['air'] = ['aqi' => $aqi, 'dust' => $dust, 'pm2_5' => $latest('pm2_5')['v'] ?? null, 'aod' => $latest('aod')['v'] ?? null,
                'cause' => $aqi['v'] <= 50 ? 'clean' : ($dust >= 50 ? 'Saharan dust' : ($fire ? 'smoke from fires' : 'local pollution or haze'))];
        }
        $out['cape'] = $latest('cape');
        $river = $latest('river');
        $out['river'] = $river && $river['v'] >= 1 ? $river : null;
        $out['watches'] = \App\Models\Watch::open()->where('location_id', $loc->id)->where('level', '!=', 'quiet')->get()
            ->map(fn ($w) => ['id' => $w->id, 'kind' => $w->kind, 'level' => $w->level, 'title' => $w->title, 'detail' => $w->detail, 'why' => $w->why,
                'confidence' => $w->confidence, 'official' => $w->official, 'url' => $w->url, 'place' => $loc->name, 'place_id' => $loc->id,
                'lat' => $w->latitude, 'lon' => $w->longitude, 'since' => $w->started_at->getTimestamp(), 'seen' => $w->seen_at->getTimestamp(), 'ended' => null])->all();
        // the map: everything within 800 km, plus this place
        $out['layers'] = ! $map ? null : collect(\App\Support\Layers::all(true))->map(fn ($fs) => array_values(array_filter($fs,
            fn ($f) => \App\Support\Geo::km($loc->latitude, $loc->longitude, $f['lat'], $f['lon']) <= 800)))->filter()->all();

        return $out;
    }

    /** The Sea page: every buoy (with 48 h charts and normal bands) and every place with a sea. */
    public function sea(): array
    {
        $chart = fn (string $n) => \App\Support\Series::chart($n, null, 48);
        $buoys = \App\Models\Point::where('kind', 'buoy')->orderBy('name')->get()->map(fn ($b) => ['name' => $b->name, 'summary' => $b->data['summary'] ?? null,
            'url' => $b->data['url'] ?? null, 'seen' => $b->seen_at?->getTimestamp(), 'lat' => $b->latitude, 'lon' => $b->longitude,
            'pres' => $chart("buoy:{$b->external_id}:pres"), 'waves' => $chart("buoy:{$b->external_id}:waves"), 'wind' => $chart("buoy:{$b->external_id}:wind")])->all();
        $coasts = collect(\App\Support\Profiles::withSea())->map(fn ($x) => ['id' => $x[0]->id, 'place' => $x[0]->name, 'sea' => $x[1]['sea']['name'],
            'now' => Snapshot::get('marine', 'loc_'.$x[0]->id)?->data['current'] ?? null,
            'next' => collect(Snapshot::get('marine', 'loc_'.$x[0]->id)?->data['hourly'] ?? [])->filter(fn ($h) => $h['t'] >= now()->getTimestamp())->take(36)->pluck('waves')->all(),
            'waves' => \App\Support\Series::chart('sea_waves', $x[0]->id, 72)])
            // one row per sea: one coast may serve several inland places
            ->groupBy('sea')->map(fn ($g) => $g->first() + ['for' => $g->pluck('place')->reject(fn ($p) => $p === $g->first()['sea'])->implode(', ')])->values()->all();

        return ['buoys' => $buoys, 'coasts' => $coasts];
    }

    /** The Mesh page: public mesh nodes near each place (heard in a day / all), the nearest to Here, and map layers. */
    public function mesh(): array
    {
        $here = Location::where('is_home', true)->first();
        $places = Location::watched()->get()->map(function ($l) {
            $km = \App\Support\Profiles::for($l)['mesh_km'];
            $pts = \App\Support\Geo::points($l->latitude, $l->longitude, $km, ['mesh_meshtastic', 'mesh_meshcore']);
            $count = fn (string $k) => ['all' => $pts->where('kind', $k)->count(),
                'active' => $pts->where('kind', $k)->filter(fn ($p) => $p->seen_at?->gt(now()->subDay()))->count()];

            return ['id' => $l->id, 'place' => $l->name, 'km' => $km, 'meshtastic' => $count('mesh_meshtastic'), 'meshcore' => $count('mesh_meshcore'),
                'trend' => \App\Support\Series::chart('mesh_active:meshtastic', $l->id, 24 * 7)];
        })->sortByDesc(fn ($x) => $x['meshtastic']['all'] + $x['meshcore']['all'])->values()->all();
        $nearest = $here ? \App\Support\Geo::points($here->latitude, $here->longitude, 150, ['mesh_meshtastic', 'mesh_meshcore'])->take(15)
            ->map(fn ($p) => ['name' => $p->name, 'kind' => $p->kind === 'mesh_meshcore' ? 'MeshCore' : 'Meshtastic', 'km' => round($p->km, 1), 'dir' => $p->dir,
                'role' => $p->data['role'] ?? null, 'seen' => $p->seen_at?->getTimestamp()])->values()->all() : [];
        $layers = collect(\App\Support\Layers::all(true))->only(['mesh_meshtastic', 'mesh_meshcore', 'places', 'watches'])->all();

        return ['places' => $places, 'nearest' => $nearest, 'layers' => $layers, 'here' => $here ? ['name' => $here->name, 'lat' => $here->latitude, 'lon' => $here->longitude] : null];
    }

    /** The Supply page: chokepoints (45 days with normal band), fuel near Mexican places, the FAO food index, oil and gold. */
    public function supply(): array
    {
        $choke = \App\Models\Point::where('kind', 'chokepoint')->get()->map(fn ($p) => ['id' => $p->external_id, 'name' => $p->name,
            'summary' => $p->data['summary'] ?? null, 'chart' => \App\Support\Series::chart("transits:{$p->external_id}", null, 24 * 45)])
            ->sortByDesc(fn ($c) => collect(['Hormuz', 'Suez', 'Bab el-Mandeb', 'Panama', 'Malacca'])->contains(fn ($m) => stripos($c['name'], $m) !== false) ? 1 : 0)->values()->all();
        $fuel = Snapshot::get('fuel_mx', 'by_place')?->data ?? [];
        $names = Location::whereIn('id', array_keys($fuel))->pluck('name', 'id');
        $q = collect($this->markets()['quotes'] ?? [])->keyBy('symbol');

        return ['chokepoints' => $choke,
            'fuel' => collect($fuel)->map(fn ($t, $id) => ['place' => $names[$id] ?? '?', 'id' => $id, 'types' => $t,
                'trend' => \App\Support\Series::chart('fuel:regular', (int) $id, 24 * 90)])->values()->all(),
            'food' => collect(['food', 'cereals', 'oils', 'dairy', 'meat', 'sugar'])->mapWithKeys(fn ($n) => [$n => \App\Support\Series::chart("fao:{$n}", null, 24 * 800)])->all(),
            'commodities' => $q->only(['CL=F', 'GC=F', 'MXN=X'])->values()->all()];
    }

    /** The Travel page: FAA delays (your airports first), aircraft over Here, travel advisories that changed. */
    public function travel(): array
    {
        $mine = Location::watched()->get()->map(fn ($l) => \App\Support\Profiles::for($l)['airport'])->filter()->map(fn ($a) => preg_replace('/^K/', '', $a))->unique()->values();
        $faa = Snapshot::get('faa', 'current')?->data ?? ['delays' => []];
        $faa['delays'] = collect($faa['delays'])->map(fn ($d) => $d + ['mine' => $mine->contains($d['airport'])])->sortByDesc('mine')->values()->all();
        $here = Location::where('is_home', true)->first();

        return ['faa' => $faa, 'mine' => $mine->all(), 'overhead' => Snapshot::get('opensky', 'here')?->data,
            'overhead_trend' => $here ? \App\Support\Series::chart('flights_over', $here->id, 72) : null,
            'advisories' => Snapshot::get('travel_advisories', 'changes')?->data ?? []];
    }

    /** The Planet vitals page: the slow trends, and the latest Earth and systems note. */
    public function planet(): array
    {
        $n = Summary::latestOf('earth_note');

        return ['vitals' => self::withReef(Snapshot::get('planet', 'vitals')?->data), 'note' => $n ? ['content' => $n->content, 'model' => $n->model, 'at' => $n->created_at->getTimestamp()] : null];
    }

    /** The Air page: each watched place's air, with its cause and normal range. */
    public function air(): array
    {
        return Location::watched()->get()->map(function ($l) {
            $a = array_intersect_key($this->around($l, false), ['air' => 1]);

            return ['id' => $l->id, 'place' => $l->name, 'layer' => $l->layer, 'air' => $a['air'] ?? null, 'aqi' => \App\Support\Series::chart('us_aqi', $l->id, 72),
                'dust' => \App\Support\Series::chart('dust', $l->id, 72)];
        })->filter(fn ($x) => $x['air'])->sortByDesc(fn ($x) => $x['air']['aqi']['v'])->values()->all();
    }

    /** Early-warning watches: open ones (urgent first), plus, for the Watches page, the last week's ended ones and the quiet log. */
    public function watches(bool $history = false): array
    {
        $show = fn ($w) => ['id' => $w->id, 'kind' => $w->kind, 'level' => $w->level, 'title' => $w->title, 'detail' => $w->detail,
            'why' => $w->why, 'confidence' => $w->confidence, 'official' => $w->official, 'url' => $w->url,
            'place' => $w->location?->name, 'place_id' => $w->location_id, 'lat' => $w->latitude, 'lon' => $w->longitude,
            'since' => $w->started_at->getTimestamp(), 'seen' => $w->seen_at->getTimestamp(), 'ended' => $w->ended_at?->getTimestamp()];
        $open = \App\Models\Watch::open()->with('location')->get()
            ->sortBy([fn ($a, $b) => $b->rank() <=> $a->rank(), fn ($a, $b) => $b->started_at <=> $a->started_at])->values();
        $out = ['open' => $open->where('level', '!=', 'quiet')->map($show)->values()->all(),
            'learning_until' => config('engine.watches.learning_until')];
        if ($history) {
            $out['quiet'] = $open->where('level', 'quiet')->map($show)->values()->all();
            $out['ended'] = \App\Models\Watch::whereNotNull('ended_at')->where('ended_at', '>=', now()->subDays(7))->with('location')
                ->orderByDesc('ended_at')->limit(60)->get()->map($show)->all();
            $out['push'] = ['level' => config('engine.watches.push_level'), 'on' => (bool) config('engine.watches.ntfy_topic'),
                'server' => config('engine.watches.ntfy_public_url') ?: config('engine.watches.ntfy_url'), 'topic' => config('engine.watches.ntfy_topic')];
        }

        return $out;
    }

    public function globe(): array
    {
        $events = Event::whereIn('kind', ['earthquake', 'gdacs', 'storm'])
            ->whereNotNull('latitude')
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('kind', 'earthquake')->where('occurred_at', '>=', now()->subDay()))
                ->orWhere(fn ($q) => $q->where('kind', 'gdacs')->where('occurred_at', '>=', now()->subDays(7))->where('data->type', '!=', 'DR'))
                ->orWhere(fn ($q) => $q->where('kind', 'storm')->where('occurred_at', '>=', now()->subHours(12))))
            ->orderByDesc('occurred_at')->limit(300)->get()
            ->map(fn ($e) => $this->event($e))->all();

        $launches = collect(Snapshot::get('launches', 'upcoming')?->data ?? [])
            ->filter(fn ($l) => $l['latitude'] !== null)->take(5)->values()->all();

        return [
            'events' => $events,
            'launches' => $launches,
            'iss' => $this->iss(),
            'aircraft' => Snapshot::get('mil_aircraft', 'current')?->data ?? [],
        ];
    }

    public function iss(): ?array
    {
        $cur = Snapshot::get('iss', 'current');

        return $cur ? ['current' => $cur->data, 'track' => Snapshot::get('iss', 'track')?->data ?? []] : null;
    }

    public function space(): array
    {
        $kp = Metric::where('name', 'kp_index')->where('observed_at', '>=', now()->subHours(72))
            ->orderBy('observed_at')->get()
            ->map(fn ($m) => ['t' => $m->observed_at->toIso8601String(), 'v' => $m->value])->all();
        $alerts = Event::where('kind', 'space_alert')->orderByDesc('occurred_at')->limit(8)->get()
            ->map(fn ($e) => $this->event($e))->all();

        $aur = Snapshot::get('aurora', 'by_place')?->data['places'] ?? [];
        $names = Location::whereIn('id', array_keys($aur))->pluck('name', 'id');

        return [
            'kp' => $kp,
            'bands' => Snapshot::get('hamqsl', 'current')?->data,
            'alerts' => $alerts,
            // Phase 2: the solar wind (with normal bands), CMEs, aurora by place, radio reality, small bodies
            'wind' => ['speed' => \App\Support\Series::chart('sw_speed', null, 24), 'density' => \App\Support\Series::chart('sw_density', null, 24),
                'bz' => \App\Support\Series::chart('sw_bz', null, 24)],
            'kp_forecast' => Snapshot::get('solar_wind', 'kp_forecast')?->data ?? [],
            'cmes' => ($c = Snapshot::get('donki', 'cmes')?->data) ? ['cmes' => $c['cmes'],
                'arrivals' => array_values(array_filter($c['arrivals'], fn ($a) => $a['arrival'] >= now()->subHours(12)->getTimestamp()))] : null,
            'aurora' => collect($aur)->filter(fn ($p) => $p > 0)->sortDesc()->take(8)->map(fn ($p, $id) => ['place' => $names[$id] ?? '?', 'chance' => $p])->values()->all(),
            'wspr' => Snapshot::get('wspr', 'bands')?->data ?? [],
            'small' => Snapshot::get('jpl', 'small_bodies')?->data,
        ];
    }

    public function launches(int $limit = 6): array
    {
        return array_slice(Snapshot::get('launches', 'upcoming')?->data ?? [], 0, $limit);
    }

    /** Latest situation report, plus the last non-quiet one (so a quiet hour doesn't hide it). */
    public function situation(): array
    {
        $fmt = fn ($s) => $s ? ['id' => $s->id, 'content' => $s->content, 'model' => $s->model, 'seconds' => $s->seconds,
            'at' => $s->created_at->toIso8601String(), 'since' => $s->meta['since'] ?? null, 'quiet' => $s->meta['quiet'] ?? false,
            'findings' => $s->meta['findings'] ?? [], 'headline_count' => $s->meta['headline_count'] ?? 0,
            'items' => $s->meta['items'] ?? null] : null;
        $latest = Summary::latestOf('situation');
        $lastLoud = $latest && ($latest->meta['quiet'] ?? false)
            ? Summary::where('kind', 'situation')->where('meta->quiet', false)->latest()->first() : null;

        return ['latest' => $fmt($latest), 'previous' => $fmt($lastLoud)];
    }

    /** Status tiles for internet services, problems first. */
    public function services(): array
    {
        return Snapshot::get('services', 'services')?->data ?? [];
    }

    /** Cybersecurity and internet-outage panel data. */
    public function cyber(int $limit = 10): array
    {
        $ev = fn (string $kind, int $n, ?\Closure $q = null) => Event::where('kind', $kind)->when($q, $q)
            ->orderByDesc('occurred_at')->limit($n)->get()->map(fn ($e) => [
                'id' => $e->id, 'title' => $e->title, 'severity' => $e->severity, 'at' => $e->occurred_at->toIso8601String(),
                'url' => $e->url, 'data' => $e->data,
            ])->all();

        return [
            'infocon' => Snapshot::get('sans_infocon', 'current')?->data,
            'kev' => (Snapshot::get('cisa_kev', 'summary')?->data ?? []) + ['recent' => $ev('kev', $limit)],   // no summary yet: no crash
            'breaches' => $ev('breach', 6),
            'ransomware' => (Snapshot::get('ransomware', 'stats')?->data ?? []) + [
                'critical' => $ev('ransomware', 8, fn ($q) => $q->where('data->critical', true))],
            'internet' => $ev('internet_outage', 12, fn ($q) => $q->where('data->datasource', '!=', 'bgp')
                ->where('occurred_at', '>=', now()->subDay())->where('data->hours', '>=', 0.5)),
            'headlines' => collect($this->headlines(45, 6, 'cyber'))->reject(fn ($h) => self::isProductNews($h['title']))->take(30)->values()->all(),
            'products' => $this->cyberProducts(),
        ];
    }

    /**
     * "X launches / unveils / introduces / now available…" — but not patches, flaws or attacks
     * ("releases emergency patch" is security news, not a product).
     */
    public static function isProductNews(string $title): bool
    {
        return preg_match('/\b(launch(es|ed)?|unveil(s|ed)?|introduc(es|ed|ing)|new (infosec |security )?products of the week|debut(s|ed)?|rolls? out|rolled out|now available|generally available|'
                .'general availability|announces? (the )?(new|availability|launch|general)|releases? (new|its|a|an)\b|expands? (\S+ ){0,2}(platform|portfolio|support|capabilit)|'
                .'adds? \S+ (capabilit|feature|support|protection))/i', $title)
            && ! preg_match('/\b(patch(es|ed)?|fix(es|ed)?|vulnerab|flaw|exploit|CVE-|zero-day|0-day|advisory|malware|campaign|attack|breach|ransomware|'
                .'hack(ed|ers)?|stole|leak)/i', $title);
    }

    /** New security products & services announced in the last 14 days (from the cyber news feeds). */
    public function cyberProducts(int $limit = 20): array
    {
        $names = collect(\App\Support\Sources::all())->map(fn ($s) => $s['name']);

        $productFeeds = self::sourcesIn('cyber_products');   // all industry news there: drop deals, money, people moves and reports
        $notProduct = '/\b(acquir|acquisition|merger|funding|raises \$|series [a-e]\b|ipo\b|appoint|hires|jobs available|report|survey|study)/i';

        return Headline::whereIn('source_key', array_merge(self::sourcesIn('cyber'), $productFeeds))->where('published_at', '>=', now()->subDays(14))
            ->orderByDesc('published_at')->limit(400)->get()
            ->filter(fn ($h) => in_array($h->source_key, $productFeeds) ? ! preg_match($notProduct, $h->title) : self::isProductNews($h->title))
            ->unique('title')->take($limit)
            ->map(fn ($h) => ['id' => $h->id, 'title' => $h->title, 'url' => $h->url, 'source' => $names[$h->source_key] ?? $h->source_key,
                'at' => $h->published_at?->toIso8601String()])->values()->all();
    }

    /**
     * Clock facts for a time zone: its UTC offset now (minutes) and the next daylight-saving change
     * within a year ({at, offset}), or null for places that never change (Phoenix, Tokyo).
     */
    public static function clock(string $tz): array
    {
        $zone = new \DateTimeZone($tz);
        $now = new \DateTimeImmutable('now', $zone);
        $offset = $zone->getOffset($now);
        // the list starts with the state AT the start time: only later entries that change the offset are real changes
        $next = collect($zone->getTransitions($now->getTimestamp(), $now->modify('+1 year')->getTimestamp()))
            ->first(fn ($t) => $t['ts'] > $now->getTimestamp() && $t['offset'] !== $offset);

        return ['offset' => intdiv($offset, 60),
            'next' => $next ? ['at' => date(DATE_ATOM, $next['ts']), 'offset' => intdiv($next['offset'], 60)] : null];
    }

    /**
     * Everything about one place: its card data, forecast, warnings, headlines that mention it
     * (or its hub), local news for home's region, quakes/disasters within 500 km, internet disruptions in
     * its country, claims that mention it, and the places that use it as their hub.
     */
    public function place(int $id): ?array
    {
        $loc = Location::find($id);
        if (! $loc) {
            return null;
        }
        $card = collect($this->locations())->firstWhere('id', $id);
        $names = collect($loc->newsNames())->concat($loc->hub ? $loc->hub->newsNames() : [])->filter(fn ($n) => mb_strlen($n) >= 4)->unique();
        $src = collect(\App\Support\Sources::all())->map(fn ($s) => $s['name']);
        $news = $names->isEmpty() ? collect() : Headline::where('published_at', '>=', now()->subDays(7))
            ->where(fn ($q) => $names->each(fn ($n) => $q->orWhere('title', 'like', "%{$n}%")->orWhere('title_en', 'like', "%{$n}%")))
            ->orderByDesc('published_at')->limit(80)->get()
            ->filter(fn ($h) => $names->contains(fn ($n) => preg_match('/(?<![\p{L}])'.preg_quote($n, '/').'(?![\p{L}])/iu', $h->englishTitle().' '.$h->title)));
        // a place in home's own region also gets home's local outlets
        $home = Location::where('is_home', true)->first(['country', 'region']);
        if ($home && $loc->region && $loc->country === $home->country && $loc->region === $home->region) {
            $news = $news->concat(Headline::whereIn('source_key', self::sourcesIn('local'))->orderByDesc('published_at')->limit(15)->get());
        }
        $news = $news->unique('id')->sortByDesc('published_at')->take(25)->map(fn ($h) => ['id' => $h->id, 'title' => $h->englishTitle(),
            'url' => $h->url, 'source' => (self::outletInSummary($h->source_key) && $h->summary) ? $h->summary : (self::short($h->source_key) ?? $src[$h->source_key] ?? $h->source_key),
            'category' => collect(\App\Support\Sources::all())[$h->source_key]['category'] ?? null,
            'at' => $h->published_at?->toIso8601String()])->values()->all();

        $km = function ($lat, $lon) use ($loc) {
            $r = M_PI / 180;
            $a = sin(($lat - $loc->latitude) * $r / 2) ** 2 + cos($loc->latitude * $r) * cos($lat * $r) * sin(($lon - $loc->longitude) * $r / 2) ** 2;

            return 6371 * 2 * atan2(sqrt($a), sqrt(1 - $a));
        };
        $nearby = Event::whereIn('kind', ['earthquake', 'gdacs', 'storm'])->whereNotNull('latitude')->where('occurred_at', '>=', now()->subDays(7))->get()
            ->map(fn ($e) => $this->event($e) + ['km' => (int) round($km($e->latitude, $e->longitude))])
            ->filter(fn ($e) => $e['km'] <= ($e['kind'] === 'storm' ? 1000 : 500))->sortBy('km')->take(10)->values()->all();   // storms reach further
        $internet = $loc->country ? Event::where('kind', 'internet_outage')->where('data->code', $loc->country)
            ->where('occurred_at', '>=', now()->subDays(7))->orderByDesc('occurred_at')->limit(5)->get()
            ->map(fn ($e) => ['title' => $e->title, 'at' => $e->occurred_at->toIso8601String(), 'hours' => $e->data['hours'] ?? null])->all() : [];
        $claims = collect(app(Analyst::class)->claims(200))
            ->filter(fn ($c) => $names->contains(fn ($n) => preg_match('/(?<![\p{L}])'.preg_quote($n, '/').'(?![\p{L}])/iu', $c['text'])))
            ->take(5)->values()->all();

        // stories: those naming this place (or its hub), then the biggest in its country
        $live = \App\Services\Stories::top(150, 0.3)->reject(fn ($s) => \App\Support\Kinds::leftOut($s->kind));
        $naming = $names->isEmpty() ? collect() : $live->filter(fn ($s) => $names->contains(fn ($n) => preg_match('/(?<![\p{L}])'.preg_quote($n, '/').'(?![\p{L}])/iu',
            $s->title.' '.implode(' ', $s->known ?? []).' '.implode(' ', $s->places ?? []))));
        $country = \App\Support\Gazetteer::byIso((string) $loc->country);
        $inCountry = $country ? $live->filter(fn ($s) => in_array($country, $s->countries ?? [], true))->diff($naming)->take(6) : collect();

        return [
            'stories' => ['naming' => $naming->take(8)->map(fn ($s) => \App\Services\Stories::present($s))->values()->all(),
                'country' => $country, 'in_country' => $inCountry->map(fn ($s) => \App\Services\Stories::present($s))->values()->all()],
            'place' => $card + ['aliases' => $loc->aliases],
            'around' => $this->around($loc),
            'image' => ($loc->region ? \App\Support\Images::wikipedia("{$loc->name}, {$loc->region}") : null) ?? \App\Support\Images::wikipedia($loc->name),
            'forecast' => $this->forecast($id),
            'warnings' => $this->warnings($id),
            'news' => $news,
            'nearby' => $nearby,
            'internet' => $internet,
            'claims' => $claims,
            'served' => Location::where('hub_id', $id)->ordered()->get(['id', 'name'])->toArray(),
            // what is going on there (the places batch, Support/Happenings): "Coming up" and "Local news" on the page
            'happenings' => \App\Support\Happenings::gather($loc),
        ];
    }

    /** Search: places by name or alias, headlines from the last 30 days, and tracked claims. */
    public function search(string $q): array
    {
        $q = trim($q);
        if (mb_strlen($q) < 2) {
            return ['q' => $q, 'places' => [], 'headlines' => [], 'claims' => [], 'stories' => [], 'found' => []];
        }
        $like = '%'.$q.'%';
        $cats = collect(\App\Support\Sources::all())->map(fn ($x) => $x['category']);
        $names = collect(\App\Support\Sources::all())->map(fn ($x) => $x['name']);

        // full-text search (Services\Search): inside articles, feed summaries and facts, ranked by relevance; word forms match
        try {
            $search = app(Search::class);
            $found = collect($search->find($q, ['article', 'fact'], 20))->map(function ($r) {
                $story = $r['kind'] === 'fact' ? \App\Models\StoryFact::find($r['ref'])?->story_id
                    : \App\Models\StoryItem::where('item_type', 'headline')->where('item_id', \App\Models\Article::find($r['ref'])?->headline_id)->value('story_id');

                return $r + ['story_id' => $story];
            })->all();
        } catch (\Throwable) {
            $found = [];
        }

        return [
            'q' => $q,
            'found' => $found,
            'places' => Location::where('is_active', true)->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('aliases', 'like', $like)
                ->orWhere('region', 'like', $like))->ordered()->limit(12)->get(['id', 'name', 'region', 'country', 'layer'])->toArray(),
            'headlines' => Headline::where('published_at', '>=', now()->subDays(30))->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('title_en', 'like', $like))
                ->orderByDesc('published_at')->limit(60)->get()->map(fn ($h) => ['id' => $h->id, 'title' => $h->englishTitle(), 'url' => $h->url,
                    'source' => self::short($h->source_key) ?? $names[$h->source_key] ?? $h->source_key, 'category' => $cats[$h->source_key] ?? null,
                    'at' => $h->published_at?->toIso8601String()])->all(),
            'claims' => collect(app(Analyst::class)->claims(200))->filter(fn ($c) => mb_stripos($c['text'], $q) !== false)->take(10)->values()->all(),
            'stories' => \App\Models\Story::whereNull('merged_into')->where('last_seen_at', '>=', now()->subDays(14))->where('importance', '>', 0)
                ->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('known', 'like', $like)->orWhere('countries', 'like', $like)->orWhere('places', 'like', $like))
                ->orderByDesc('last_seen_at')->limit(12)->get()->map(fn ($s) => \App\Services\Stories::present($s))->all(),
        ];
    }

    /** Sky & calendar: upcoming events (next 60 days) and holidays today/tomorrow at home. */
    public function sky(int $days = 60): array
    {
        // the same holiday in both countries (Christmas, New Year) becomes one row: "Mexico & US · Navidad"
        $events = collect(Snapshot::get('sky_calendar', 'events')?->data ?? [])
            ->groupBy(fn ($e) => $e['kind'] === 'holiday' ? 'h|'.$e['date'].'|'.$e['title'] : 'x|'.$e['at'].'|'.$e['title'])
            ->map(function ($g) {
                if ($g->count() === 1 || $g->first()['kind'] !== 'holiday') {
                    return $g->first();
                }
                $countries = $g->map(fn ($e) => explode(' · ', $e['detail'] ?? '')[0])->unique()->implode(' & ');
                $local = $g->map(fn ($e) => explode(' · ', $e['detail'] ?? '')[1] ?? null)->filter()->first();

                return array_merge($g->first(), ['detail' => $countries.($local ? " · {$local}" : '')]);
            })->values();
        $tz = Location::where('is_home', true)->value('timezone') ?? 'UTC';
        $today = now($tz)->toDateString();
        $tomorrow = now($tz)->addDay()->toDateString();

        return [
            'today' => $today,
            'events' => $events->filter(fn ($e) => $e['date'] >= $today && $e['date'] <= now($tz)->addDays($days)->toDateString())->values()->all(),
            'holidays_today' => $events->where('kind', 'holiday')->where('date', $today)->values()->all(),
            'holidays_tomorrow' => $events->where('kind', 'holiday')->where('date', $tomorrow)->values()->all(),
        ];
    }

    /** Active official warnings (CAP), our locations first; `place` is the location name if it is one of ours. */
    public function warnings(?int $locationId = null): array
    {
        $places = Location::pluck('name', 'id');

        return collect(Snapshot::get('warnings', 'active')?->data ?? [])
            ->when($locationId, fn ($c) => $c->where('location_id', $locationId))
            ->map(fn ($a) => $a + ['place' => $a['location_id'] ? $places[$a['location_id']] ?? null : null])->values()->all();
    }

    /** Official announcements (governments, UN, WHO) + travel advisory changes and current Level 4 countries. */
    public function official(int $limit = 40): array
    {
        $names = collect(\App\Support\Sources::all())->map(fn ($s) => $s['name']);
        $levels = Snapshot::get('travel_advisories', 'levels')?->data ?? [];

        return [
            'headlines' => Headline::whereIn('source_key', self::sourcesIn('official'))->orderByDesc('published_at')->limit($limit)->get()
                ->map(fn ($h) => ['id' => $h->id, 'title' => $h->title, 'url' => $h->url, 'source' => $names[$h->source_key] ?? $h->source_key,
                    'published_at' => $h->published_at?->toIso8601String(), 'topics' => \App\Support\Topics::matches($h->title)])->all(),
            'travel_changes' => Snapshot::get('travel_advisories', 'changes')?->data ?? [],
            'do_not_travel' => collect($levels)->filter(fn ($l) => $l['level'] === 4)->keys()->sort()->values()->all(),
            'mexico_level' => $levels['Mexico']['level'] ?? null,
        ];
    }

    /**
     * ATTENTION data (kept apart from news): prediction-market odds, rising searches,
     * Wikipedia spikes, Mastodon trends. Items matching the reader's topics carry `topics`.
     */
    public function pulse(): array
    {
        $mark = fn (array $rows, callable $text) => array_map(fn ($r) => $r + ['topics' => \App\Support\Topics::matches($text($r))], $rows);
        $markets = $mark(Snapshot::get('prediction_markets', 'markets')?->data ?? [], fn ($m) => $m['event'].' '.$m['question']);
        // your topics first, then by how much the odds moved weighted by how much money is behind them
        $weight = fn ($m) => abs($m['change_24h'] ?? 0) * sqrt(max(1, $m['vol24_usd'] ?: ($m['vol24_mana'] ?? 0) / 100) / 100_000);
        usort($markets, fn ($a, $b) => [count($b['topics']) > 0, $weight($b)] <=> [count($a['topics']) > 0, $weight($a)]);
        // worldwide first (rising in three or more of the countries we read; then in two), then each country
        $searches = [];
        $g = Snapshot::get('search_trends', 'global')?->data ?? [];
        $world = array_values(array_filter([...($g['worldwide'] ?? []), ...($g['shared'] ?? [])], fn ($t) => ! $t['sports'] && ! \App\Support\Sports::is($t['query'], $t['news'][0]['title'] ?? '')));
        if ($world) {
            $searches['WORLD'] = $mark(array_slice($world, 0, 12), fn ($t) => $t['query'].' '.($t['news'][0]['title'] ?? ''));
        }
        foreach (\App\Support\Sources::get('search_trends')['countries'] ?? ['US', 'MX'] as $geo) {
            $rows = array_values(array_filter(Snapshot::get('search_trends', $geo)?->data ?? [], fn ($t) => ! $t['sports']));
            if ($rows) {
                $searches[$geo] = $mark(array_slice($rows, 0, 12), fn ($t) => $t['query'].' '.($t['news'][0]['title'] ?? ''));
            }
        }
        $wiki = Snapshot::get('wikipedia', 'top')?->data;

        return [
            'markets' => array_slice($markets, 0, 24),
            'searches' => $searches,
            'wikipedia' => $wiki ? ['date' => $wiki['date'], 'spikes' => $mark($wiki['spikes'] ?? [], fn ($a) => $a['title'])] : null,
            'mastodon' => Snapshot::get('mastodon', 'trends')?->data,
            'bluesky' => ($b = Snapshot::get('bluesky', 'trends')?->data) ? [
                'posts_last_hour' => $b['posts_last_hour'] ?? 0, 'baseline_hours' => $b['baseline_hours'] ?? 0, 'updated' => $b['updated'] ?? null,
                'hashtags' => array_slice($b['hashtags'] ?? [], 0, 15), 'hashtags_rising' => array_slice($b['hashtags_rising'] ?? [], 0, 10),
                'links' => array_slice(array_values(array_filter($b['links'] ?? [], fn ($l) => $l['title'])), 0, 10),
                'links_rising' => array_slice(array_values(array_filter($b['links_rising'] ?? [], fn ($l) => $l['title'])), 0, 8),
                'topic_counts' => $b['topic_counts_1h'] ?? [], 'topic_posts' => array_slice($b['topic_posts'] ?? [], 0, 12),
            ] : null,
            'topics' => \App\Support\Topics::all(),
        ];
    }

    /** The situation log (second kiosk): newest first. */
    public function log(int $limit = 30): array
    {
        // newest first; within the same minute (one report), most severe first
        return LogEntry::orderByDesc('created_at')->orderByDesc('id')->limit($limit * 2)->get()
            ->sortBy([[fn ($a, $b) => $b->created_at->format('Y-m-d H:i') <=> $a->created_at->format('Y-m-d H:i')], ['severity', 'desc'], ['id', 'desc']])
            ->take($limit)->values()->map(fn ($e) => [
            'id' => $e->id, 'category' => $e->category, 'severity' => $e->severity, 'headline' => $e->headline,
            'detail' => $e->detail, 'place' => $e->place, 'source' => $e->source, 'at' => $e->created_at->toIso8601String(),
        ])->all();
    }

    /** When the situation report last ran (log header). */
    public function lastCheck(): ?string
    {
        return Summary::latestOf('situation')?->created_at->toIso8601String();
    }

    /** Report history (Reports page). */
    public function reports(int $limit = 48): array
    {
        return Summary::where('kind', 'situation')->latest()->limit($limit)->get()->map(fn ($s) => [
            'id' => $s->id, 'content' => $s->content, 'model' => $s->model, 'seconds' => $s->seconds,
            'at' => $s->created_at->toIso8601String(), 'quiet' => $s->meta['quiet'] ?? false,
            'findings' => $s->meta['findings'] ?? [], 'headline_count' => $s->meta['headline_count'] ?? 0,
            'items' => $s->meta['items'] ?? null,
        ])->all();
    }

    public function markets(): array
    {
        return [
            'quotes' => Snapshot::get('markets', 'quotes')?->data ?? [],
            'updated' => Snapshot::get('markets', 'quotes')?->fetched_at?->toIso8601String(),
            'fear_greed' => Snapshot::get('fear_greed', 'current')?->data,
            'bitcoin_network' => Snapshot::get('mempool', 'current')?->data,
        ];
    }

    /** What people are reading: Wikipedia top articles, Hacker News, and the "around the web" feeds. */
    public function trending(): array
    {
        return [
            'wikipedia' => Snapshot::get('wikipedia', 'top')?->data,
            'hackernews' => Snapshot::get('hackernews', 'top')?->data ?? [],
            'web' => collect($this->headlines(60, 10, 'web'))->groupBy('source')->map->take(10)->all(),
        ];
    }

    public function summaries(): array
    {
        $out = [];
        foreach (['world_brief', 'space_brief', 'locations_brief'] as $kind) {
            $s = Summary::latestOf($kind);
            $out[$kind] = $s ? ['content' => $s->content, 'model' => $s->model, 'seconds' => $s->seconds,
                'at' => $s->created_at->toIso8601String()] : null;
        }

        return $out;
    }

    public function sources(): array
    {
        return Source::orderBy('poll_minutes')->orderBy('phase_minutes')->get()->map(fn ($s) => [
            'key' => $s->key, 'name' => $s->name, 'category' => $s->category, 'poll_minutes' => $s->poll_minutes,
            'role' => \App\Support\Sources::role($s->key),
            'schedule' => $s->schedule(),
            'health' => $s->health(), 'last_success_at' => $s->last_success_at?->toIso8601String(),
            'last_item_count' => $s->last_item_count, 'last_error' => $s->last_error,
            'consecutive_failures' => $s->consecutive_failures,
        ])->all();
    }

    private function event(Event $e): array
    {
        return [
            'id' => $e->id, 'kind' => $e->kind, 'title' => $e->title, 'severity' => $e->severity,
            'magnitude' => $e->magnitude, 'lat' => $e->latitude, 'lon' => $e->longitude,
            'at' => $e->occurred_at->toIso8601String(), 'url' => $e->url,
            'type' => $e->data['type'] ?? null, 'type_name' => $e->data['type_name'] ?? null,
            'place' => $e->data['place'] ?? $e->data['country'] ?? null,
            'message' => $e->kind === 'space_alert' ? ($e->data['message'] ?? null) : null,
        ];
    }
}
