<?php

use App\Models\Broadcast;
use App\Models\Event;
use App\Models\Location;
use App\Models\LogEntry;
use App\Models\Metric;
use App\Models\Snapshot;
use App\Support\Hourly;
use Carbon\Carbon;

function item(string $kind, int $rank, string $key, string $text, array $o = []): array
{
    return array_merge(['kind' => $kind, 'rank' => $rank, 'key' => $key, 'text' => $text, 'time' => 0], $o);
}

beforeEach(function () {
    Carbon::setTestNow('2026-11-25 16:00:00');   // a Wednesday: New York trades (11:00), Mexico too
});

afterEach(fn () => Carbon::setTestNow());

it('ranks the bible order, Bitcoin first among markets, our own last, at most five', function () {
    $items = [
        item('own', 7, 'own:1', 'The midday edition is ready.'),
        item('market', 5, 'market:^GSPC', 'The S&P 500 is up 0.8 percent in the hour, to 7,289.', ['order' => 2]),
        item('market', 5, 'market:BTC-USD', 'Bitcoin is down 2 percent in the hour, to 59,400 dollars.', ['order' => 0]),
        item('quake', 3, 'quake:1', 'A magnitude 6.2 earthquake near Tonga.'),
        item('log', 6, 'log:2', 'Hackers broke into a cloud platform.'),
        item('warning', 2, 'warning:1', 'A heat warning is out for Millbrook until 6 pm.'),
        item('story', 1, 'story:3', 'Iran denies the drone strike in Kuwait.'),
    ];
    $r = Hourly::rank($items, []);
    expect(array_column($r, 'key'))->toBe(['story:3', 'warning:1', 'quake:1', 'market:BTC-USD', 'market:^GSPC']);
    expect(array_column(Hourly::rank(array_slice($items, 0, 3), []), 'key'))->toBe(['market:BTC-USD', 'market:^GSPC', 'own:1']);
});

it('drops what was said lately and items about the same thing', function () {
    $items = [
        item('story', 1, 'story:596', 'Kenyan cult leader convicted of manslaughter for 123 deaths.'),
        item('log', 6, 'log:790', 'Kenyan cult leader convicted over 123 further deaths.'),
        item('log', 1, 'log:794', 'North Korea adopts new flag as nuclear state.'),
    ];
    expect(array_column(Hourly::rank($items, ['log:794']), 'key'))->toBe(['story:596']);
});

it('remembers what earlier hours said', function () {
    Broadcast::create(['show' => 'hourly', 'edition' => '09h', 'date' => '2026-11-25', 'status' => 'ready', 'data' => ['said' => ['log:1', 'story:2']]]);
    Broadcast::create(['show' => 'hourly', 'edition' => '10h', 'date' => '2026-11-25', 'status' => 'ready', 'data' => ['said' => ['quake:3']]]);
    expect(Hourly::said(now()))->toEqualCanonicalizing(['log:1', 'story:2', 'quake:3']);
});

it('writes the hour: the time, the count, numbered items from three, out', function () {
    $three = [item('story', 1, 'a', 'Iran denies the drone strike in Kuwait.'), item('market', 5, 'b', 'Bitcoin is down 2 percent in the hour, to 59,400 dollars.'),
        item('warning', 6, 'c', 'A winter weather advisory is out for Denver until Sunday at noon.')];
    $l = array_column(Hourly::script($three, Carbon::parse('2026-11-27 14:00', 'America/Regina')), 'text');
    expect(implode(' ', $l))->toBe("Two o'clock. Three things changed. One: Iran denies the drone strike in Kuwait. Two: Bitcoin is down 2 percent in the hour, "
        ."to 59,400 dollars. Three: a winter weather advisory is out for Denver until Sunday at noon. That's the hour.");
    expect(implode(' ', array_column(Hourly::script([item('quake', 3, 'q', 'A magnitude 6.2 earthquake near Tonga.')], Carbon::parse('2026-11-27 03:00')), 'text')))
        ->toBe("Three o'clock. One thing changed. A magnitude 6.2 earthquake near Tonga. That's the hour.");
    expect(implode(' ', array_column(Hourly::script([item('log', 6, 'h', 'Hackers have broken into the cloud platform.'), item('own', 7, 'o', 'The morning edition is ready.')],
        Carbon::parse('2026-11-27 12:00')), 'text')))
        ->toBe("Noon. Two things changed. Hackers have broken into the cloud platform. And the morning edition is ready. That's the hour.");
    expect(Hourly::script([], Carbon::parse('2026-11-27 00:00'))[0]['text'])->toStartWith('Midnight.');
});

it('finds critical and important log entries in the window only', function () {
    LogEntry::add('a', 'conflict', 3, 'North Korea adopts new flag as nuclear state');
    LogEntry::add('b', 'news', 1, 'Something small');
    LogEntry::add('c', 'markets_up', 2, 'S&P +1.1%');
    $old = LogEntry::add('d', 'disaster', 2, 'Old news');
    $old->forceFill(['created_at' => now()->subHours(3)])->save();
    $items = Hourly::log(now()->subHour(), now());
    expect($items)->toHaveCount(1)->and($items[0])->toMatchArray(['rank' => 1, 'text' => 'North Korea adopts new flag as nuclear state.']);
});

it('says a market only past its threshold, and an index only while its exchange trades', function () {
    $price = fn ($sym, $v, $minutesAgo) => Metric::create(['source_key' => 'markets', 'name' => "price:{$sym}", 'value' => $v, 'observed_at' => now()->subMinutes($minutesAgo)]);
    $price('BTC-USD', 60600, 69);
    $price('BTC-USD', 59400, 9);    // -2.0 %
    $price('^GSPC', 7300, 69);
    $price('^GSPC', 7290, 9);       // -0.14 %: under 0.7
    $m = Hourly::markets(now());
    expect($m)->toHaveCount(1)->and($m[0]['text'])->toBe('Bitcoin is down 2 percent in the hour, to 59,400 dollars.')
        ->and($m[0]['figure']['dir'])->toBe('down');

    $price('^GSPC', 7400, 4);       // +1.4 % against 69 min ago... but on a Saturday New York is shut
    Carbon::setTestNow('2026-11-28 16:00:00');
    expect(collect(Hourly::markets(now()))->pluck('figure.symbol')->all())->not->toContain('^GSPC');
});

it('counts one quake once whatever the feeds, and only big ones', function () {
    foreach ([['usgs', 'M 6.2 - 120 km SW of Nuku‘alofa, Tonga', 6.2], ['emsc', 'M 6.3 - TONGA ISLANDS', 6.3], ['usgs2', 'M 5.4 - Fiji', 5.4]] as $i => [$src, $title, $m]) {
        Event::create(['source_key' => $src, 'external_id' => "x{$i}", 'kind' => 'earthquake', 'title' => $title, 'magnitude' => $m,
            'latitude' => -21.5 + $i * 0.1, 'longitude' => -175.2, 'occurred_at' => now()->subMinutes(20 + $i)]);
    }
    $q = Hourly::quakes(now()->subHour(), now());
    expect($q)->toHaveCount(1)->and($q[0]['text'])->toBe('A magnitude 6.3 earthquake near TONGA ISLANDS.');
});

it('says a warning issued at Here or a Regular, and when it has ended', function () {
    $here = Location::create(['name' => 'Millbrook', 'latitude' => 21.1, 'longitude' => -89.45, 'timezone' => 'America/Regina', 'is_home' => true, 'layer' => 'here']);
    Location::create(['name' => 'Lisbon', 'latitude' => 38.7, 'longitude' => -9.1, 'timezone' => 'Europe/Lisbon', 'layer' => 'noticed']);
    Snapshot::put('warnings', 'active', [
        ['id' => 'w1', 'event' => 'Heat Warning', 'level' => 3, 'location_id' => $here->id, 'expires' => '2026-11-25T18:00:00-06:00', 'starts' => '2026-11-25T09:30:00-06:00'],
        ['id' => 'w2', 'event' => 'Storm Warning', 'level' => 3, 'location_id' => null, 'expires' => null],
    ]);
    $w = Hourly::warnings(now()->subHour(), now(), []);
    expect($w)->toHaveCount(1)->and($w[0])->toMatchArray(['rank' => 2, 'text' => 'A heat warning is out for Millbrook until 6 pm.']);
    // already known at the last check: nothing new
    expect(Hourly::warnings(now()->subHour(), now(), Hourly::activeWarnings()))->toBe([]);
    // lifted
    $last = Hourly::activeWarnings();
    Snapshot::put('warnings', 'active', []);
    expect(Hourly::warnings(now()->subHour(), now(), $last)[0]['text'])->toBe('The heat warning for Millbrook has ended.');
});

it('says a G2 storm when it begins, and our own editions last', function () {
    Event::create(['source_key' => 'swpc', 'external_id' => 'k6', 'kind' => 'space_alert', 'title' => 'Alert: Geomagnetic K-index of 6',
        'occurred_at' => now()->subMinutes(10), 'data' => ['type' => 'ALERT', 'scale' => 2]]);
    expect(Hourly::sky(now()->subHour(), now())[0]['text'])->toBe('A moderate geomagnetic storm has begun.');
    $news = Broadcast::create(['show' => 'news', 'edition' => 'midday', 'date' => '2026-11-25', 'status' => 'ready']);
    Broadcast::create(['show' => 'places', 'parent_id' => $news->id, 'edition' => 'midday', 'date' => '2026-11-25', 'status' => 'ready']);
    expect(Hourly::own(now()->subHour(), now()->addMinute())[0]['text'])->toBe('The midday edition and The Rounds are ready.');
});

it('finds nothing when nothing changed', function () {
    expect(Hourly::changes(now()->subHour(), now(), []))->toBe([]);
});

it('hands each hour to its presenter', function () {
    expect(Hourly::presenter(5))->toBe('robin')->and(Hourly::presenter(12))->toBe('robin')
        ->and(Hourly::presenter(13))->toBe('dash')->and(Hourly::presenter(20))->toBe('dash')
        ->and(Hourly::presenter(21))->toBe('nyx')->and(Hourly::presenter(0))->toBe('nyx')->and(Hourly::presenter(4))->toBe('nyx');
});
