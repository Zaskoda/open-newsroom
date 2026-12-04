<?php

use App\Models\Baseline;
use App\Models\Event;
use App\Models\Location;
use App\Models\Metric;
use App\Models\Point;
use App\Models\Snapshot;
use App\Models\Summary;
use App\Models\Watch;
use App\Services\Lookup;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;

// Archon's Discord lookups for data collected but not reachable before the 2026-11-30 audit (docs/AUDIT-UNUSED-DATA.md):
// watches, the planet's vitals, the sky calendar, supply chains, Bitcoin's network and the hazards below the quake list.
// `full` is the owner's people; anyone else gets public data only.

beforeEach(function () {
    Http::fake();
    Carbon::setTestNow('2026-11-30 15:00:00');
    $this->home = Location::create(['name' => 'Millbrook', 'latitude' => 21.1, 'longitude' => -89.45, 'timezone' => 'America/Regina',
        'layer' => 'here', 'is_home' => true, 'is_active' => true, 'country' => 'CA', 'region' => 'Prairie']);
    $this->lookup = fn (string $kind, string $audience = 'full') => app(Lookup::class)->run(['search' => [], 'data' => [$kind]], 'a question', $audience);
});

it('lists the open watches and the ones just ended, and keeps the ones tied to a place for the owner\'s people', function () {
    $w = fn (string $key, array $more) => Watch::create($more + ['key' => $key, 'kind' => 'storm', 'level' => 'heads_up', 'confidence' => 'measured',
        'started_at' => now()->subHours(5), 'seen_at' => now()->subMinutes(10)]);
    $w('s1', ['title' => 'Tropical Storm Sara could reach the Gulf coast', 'detail' => '45 kt, 300 km east', 'why' => 'Port Lavaca is on that coast',
        'location_id' => $this->home->id, 'level' => 'urgent']);
    $w('k1', ['title' => 'Geomagnetic storm watch: Kp 6 forecast', 'kind' => 'space']);
    $w('q1', ['title' => 'A quiet log line', 'level' => 'quiet']);
    $w('old', ['title' => 'Swell at Port Lavaca has eased', 'location_id' => $this->home->id, 'ended_at' => now()->subHours(20)]);
    $w('older', ['title' => 'Something from last week', 'ended_at' => now()->subDays(5)]);

    $full = ($this->lookup)('watches');
    expect($full)->toContain('EARLY-WARNING WATCHES')
        ->toContain('[urgent] Tropical Storm Sara could reach the Gulf coast: 45 kt, 300 km east')
        ->toContain('at Millbrook: Port Lavaca is on that coast')
        ->toContain('[heads up] Geomagnetic storm watch: Kp 6 forecast')
        ->toContain("Ended in the last two days:\n- Swell at Port Lavaca has eased")
        ->not->toContain('A quiet log line')->not->toContain('Something from last week');
    expect(strpos($full, 'Tropical Storm Sara'))->toBeLessThan(strpos($full, 'Geomagnetic'));   // urgent first

    $public = ($this->lookup)('watches', 'stranger');
    expect($public)->toContain('public ones only')->toContain('Geomagnetic storm watch')
        ->not->toContain('Sara')->not->toContain('Millbrook')->not->toContain('Port Lavaca');
});

it('gives the planet\'s vitals to anyone, and the Earth note only to the owner\'s people', function () {
    Snapshot::put('planet', 'vitals', ['enso' => ['oni' => 0.6, 'state' => 'weak El Niño', 'season' => 'SON 2026'],
        'coral' => ['alert' => 'Watch', 'dhw' => 1.2, 'sst' => 29.4, 'anomaly' => 0.8, 'date' => '2026-11-28'],
        'co2' => ['ppm' => 427.14, 'change' => 2.4, 'date' => '2026-11-22'], 'ice_north' => ['mkm2' => 9.8, 'anomaly' => -0.9, 'date' => '2026-11-29']]);
    Summary::create(['kind' => 'earth_note', 'content' => 'The sea at Port Lavaca is calm and diesel at home is steady.', 'model' => 'test', 'input_hash' => 'x']);

    $full = ($this->lookup)('planet');
    expect($full)->toContain("THE PLANET'S VITALS")
        ->toContain('El Niño–Southern Oscillation: weak El Niño, ocean index (ONI) +0.6 for SON 2026')
        ->toContain('Coral heat stress on the Mesoamerican reef (NOAA Coral Reef Watch): Watch, 1.2 degree heating weeks')
        ->toContain('Carbon dioxide at Mauna Loa: 427.1 ppm, +2.4 in a year')
        ->toContain('Arctic sea ice: 9.80 million km², 0.90 million km² below normal for the date')
        ->toContain('EARTH AND SYSTEMS NOTE')->toContain('The sea at Port Lavaca is calm');
    expect(($this->lookup)('planet', 'stranger'))->toContain('weak El Niño')->not->toContain('EARTH AND SYSTEMS NOTE')->not->toContain('Port Lavaca');
});

it('reads the sky calendar: eclipses, meteors and full moons for anyone, holidays and home times for the owner\'s people', function () {
    Snapshot::put('sky_calendar', 'events', [
        ['date' => '2026-12-05', 'time' => '10:21', 'kind' => 'moon', 'title' => 'Last Quarter', 'detail' => null, 'at' => '2026-12-05T16:21:00+00:00'],
        ['date' => '2026-12-12', 'time' => null, 'kind' => 'holiday', 'title' => 'Day of the Virgin of Guadalupe', 'detail' => 'Mexico · Día de la Virgen de Guadalupe', 'at' => '2026-12-12T18:00:00+00:00'],
        ['date' => '2026-12-14', 'time' => null, 'kind' => 'meteor', 'title' => 'Geminids meteor shower peak', 'detail' => 'up to ~150/hour · moon 20% lit · good viewing', 'at' => '2026-12-14T09:00:00+00:00'],
        ['date' => '2026-12-21', 'time' => '09:50', 'kind' => 'season', 'title' => 'December solstice (shortest day)', 'detail' => 'northern hemisphere', 'at' => '2026-12-21T15:50:00+00:00'],
        ['date' => '2026-12-24', 'time' => '20:28', 'kind' => 'moon', 'title' => 'Full Moon', 'detail' => null, 'at' => '2026-12-25T02:28:00+00:00'],
        ['date' => '2027-01-20', 'time' => '22:00', 'kind' => 'eclipse', 'title' => 'Total lunar eclipse', 'detail' => 'night-time at home: likely visible', 'at' => '2027-01-21T04:00:00+00:00'],
    ]);
    $full = ($this->lookup)('sky');
    expect($full)->toContain('THE SKY AND THE CALENDAR')->toContain('Geminids meteor shower peak (up to ~150/hour, moon 20% lit, good viewing)')
        ->toContain('Day of the Virgin of Guadalupe (public holiday, Mexico')->toContain('Full Moon')->toContain('20:28 home time')
        ->toContain('Total lunar eclipse (night-time at home: likely visible)')->not->toContain('Last Quarter');
    $public = ($this->lookup)('sky', 'stranger');
    expect($public)->toContain('Geminids')->toContain('Fri 25 Dec: Full Moon')->toContain('Total lunar eclipse')
        ->not->toContain('Guadalupe')->not->toContain('home')->not->toContain('Last Quarter');
});

it('looks up supply chains: chokepoints with their usual, the food index with its change, and fuel only for the owner\'s people', function () {
    Point::create(['kind' => 'chokepoint', 'source_key' => 'portwatch', 'external_id' => 'chokepoint6', 'name' => 'Strait of Hormuz', 'latitude' => 26.6, 'longitude' => 56.4,
        'data' => ['summary' => '61 ships on 2026-11-28 (22 tankers)'], 'seen_at' => now()->subDays(2)]);
    Baseline::create(['name' => 'transits:chokepoint6', 'location_id' => null, 'hour' => null, 'mean' => 104.4, 'sd' => 9, 'p10' => 92, 'p90' => 116, 'n' => 45, 'computed_at' => now()]);
    foreach (range(0, 12) as $k) {
        Metric::create(['source_key' => 'fao_food', 'name' => 'fao:food', 'value' => $k === 0 ? 130.0 : ($k === 1 ? 128.0 : 120.0), 'observed_at' => now()->startOfMonth()->subMonths($k + 1)]);
    }
    Snapshot::put('fuel_mx', 'by_place', [$this->home->id => ['regular' => ['median' => 23.49, 'min' => 22.9, 'max' => 24.1, 'stations' => 14],
        'diesel' => ['median' => 25.8, 'min' => 25.1, 'max' => 26.3, 'stations' => 12]]]);

    $full = ($this->lookup)('supply');
    expect($full)->toContain('SHIPS THROUGH THE CHOKEPOINTS')->toContain('- Strait of Hormuz: 61 ships on 2026-11-28 (22 tankers); usually about 104 a day.')
        ->toContain('FAO FOOD PRICE INDEX (2014–2016 = 100): 130.0 for October 2026, +1.6% on the month before, +8.3% on a year earlier.')
        ->toContain('FUEL PRICES')->toContain('- Millbrook: regular 23.49, diesel 25.80 pesos a litre');
    expect(($this->lookup)('supply', 'stranger'))->toContain('Strait of Hormuz')->toContain('FAO FOOD PRICE INDEX')
        ->not->toContain('FUEL PRICES')->not->toContain('Millbrook');
});

it('puts Bitcoin first in markets, with its network and the fear and greed index right after it', function () {
    Snapshot::put('markets', 'quotes', [['symbol' => '^GSPC', 'name' => 'S&P 500', 'price' => 7000, 'change_pct' => 0.4, 'currency' => 'USD'],
        ['symbol' => 'BTC-USD', 'name' => 'Bitcoin', 'price' => 91234.5, 'change_pct' => -1.2, 'currency' => 'USD']]);
    Snapshot::put('mempool', 'current', ['fees' => ['fastestFee' => 48, 'halfHourFee' => 30, 'hourFee' => 22, 'economyFee' => 8, 'minimumFee' => 1],
        'height' => 925301, 'mempool_tx' => 184322, 'mempool_vsize_mb' => 96.5]);
    Snapshot::put('fear_greed', 'current', ['value' => 18, 'label' => 'Extreme Fear', 'yesterday' => 30, 'week_ago' => 52]);
    Baseline::create(['name' => 'btc_fee_fast', 'location_id' => null, 'hour' => null, 'mean' => 6, 'sd' => 4, 'p10' => 2, 'p90' => 12, 'n' => 500, 'computed_at' => now()]);

    $all = explode("\n", ($this->lookup)('markets', 'stranger'));
    $lines = array_slice($all, collect($all)->search(fn ($l) => str_starts_with($l, 'MARKETS (')));
    $at = fn (string $s) => collect($lines)->search(fn ($l) => str_contains($l, $s));
    expect($lines[1])->toStartWith('- Bitcoin: 91,234.50 USD')
        ->and($lines[2])->toBe('- Bitcoin network (mempool.space): fees 48 sat/vB for the next block, 30 within half an hour, 22 within an hour, 8 economy (unusually high for the network); 184,322 transactions waiting (96.5 MB); block height 925,301')
        ->and($lines[3])->toContain('Crypto fear and greed index: 18 (Extreme Fear); yesterday 30, a week ago 52')
        ->and($at('S&P 500'))->toBe(4);
});

it('tells the hazards below the quake list: tropical systems of every strength, volcanoes, severe storms and fires', function () {
    Snapshot::put('nhc_storms', 'active', [['id' => 'al182026', 'name' => 'Sara', 'classification' => 'TS', 'intensity' => '45', 'pressure' => '1000',
        'movementDir' => 280, 'movementSpeed' => 9, 'latitudeNumeric' => 16.2, 'longitudeNumeric' => -84.1, 'lastUpdate' => now()->toIso8601String()],
        ['id' => 'ep222026', 'name' => 'Twenty-Two', 'classification' => 'TD', 'intensity' => '30', 'pressure' => '1006', 'movementDir' => 0, 'movementSpeed' => 0]]);
    Event::create(['kind' => 'volcano', 'source_key' => 'volcanoes', 'external_id' => 'v1', 'title' => 'Etna (Italy): new activity', 'severity' => 2,
        'latitude' => 37.75, 'longitude' => 14.99, 'occurred_at' => now()->subDays(2), 'data' => ['status' => 'New Activity', 'summary' => 'Strombolian activity at the summit craters.']]);
    Snapshot::put('volcanoes', 'us_elevated', [['name' => 'Kilauea', 'observatory' => 'HVO', 'color' => 'ORANGE', 'alert' => 'WATCH', 'sent' => 0, 'url' => '']]);
    Event::create(['kind' => 'eonet', 'source_key' => 'eonet', 'external_id' => 'e1', 'title' => 'Severe Tropical Cyclone Fina', 'severity' => 2, 'magnitude' => 75,
        'latitude' => -14, 'longitude' => 130, 'occurred_at' => now()->subHours(8), 'data' => ['category_id' => 'severeStorms', 'magnitude_unit' => 'kts']]);
    Event::create(['kind' => 'fire', 'source_key' => 'eonet', 'external_id' => 'f1', 'title' => 'Wildfire near Valparaíso, Chile', 'severity' => 1,
        'latitude' => -33, 'longitude' => -71.6, 'occurred_at' => now()->subDay(), 'data' => ['category_id' => 'wildfires']]);
    Event::create(['kind' => 'eonet', 'source_key' => 'eonet', 'external_id' => 'e2', 'title' => 'Dust over the Sahara', 'severity' => 1,
        'latitude' => 20, 'longitude' => 5, 'occurred_at' => now()->subHours(8), 'data' => ['category_id' => 'dustHaze']]);

    $out = ($this->lookup)('hazards', 'stranger');
    expect($out)->toContain('TROPICAL SYSTEMS ACTIVE NOW (NOAA National Hurricane Center; every strength)')
        ->toContain('- Tropical Storm Sara: winds 45 kt (83 km/h), pressure 1000 mb, moving west at 9 mph (14 km/h).')
        ->toContain('- Tropical Depression Twenty-Two: winds 30 kt (56 km/h), pressure 1006 mb')
        ->toContain('- Etna (Italy): new activity (reported 28 Nov): Strombolian activity at the summit craters.')
        ->toContain('US volcanoes at an elevated alert level (USGS): Kilauea (watch, aviation code orange)')
        ->toContain('[severe storm] Severe Tropical Cyclone Fina (75 kts)')->toContain('[wildfire] Wildfire near Valparaíso, Chile')
        ->not->toContain('Dust over the Sahara');
    expect(strpos($out, 'Sara'))->toBeLessThan(strpos($out, 'Twenty-Two'));
});

it('brings the new records up by their own words, and only by them', function () {
    $l = app(Lookup::class);
    expect($l->auto('is El Niño coming back this winter?')['data'])->toBe(['planet'])
        ->and($l->auto('any meteor showers this week?')['data'])->toBe(['sky'])
        ->and($l->auto('how many ships went through the Strait of Hormuz?')['data'])->toBe(['supply'])
        ->and($l->auto('what are bitcoin fees like right now')['data'])->toBe(['markets'])
        ->and($l->auto('any early warnings for us?')['data'])->toBe(['watches'])
        ->and($l->auto('is that tropical storm getting stronger?')['data'])->toBe(['hazards'])
        ->and($l->auto('she watches the news every night')['data'])->toBe([])
        ->and($l->auto('lunch was good')['data'])->toBe([]);
});

it('keeps every new record inside the briefing\'s cap', function () {
    foreach (range(1, 40) as $k) {
        Watch::create(['key' => "w{$k}", 'kind' => 'air', 'level' => 'heads_up', 'title' => str_repeat("Air watch {$k} ", 12), 'detail' => str_repeat('detail ', 40),
            'started_at' => now(), 'seen_at' => now()]);
    }
    $out = app(Lookup::class)->run(['search' => [], 'data' => ['watches', 'hazards', 'supply', 'planet']], 'everything', 'full');
    expect(mb_strlen($out))->toBeLessThanOrEqual(Lookup::MAX);
});
