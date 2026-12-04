<?php

use App\Support\LongWay;
use App\Support\Say;

/** A place's facts as LongWay::facts() gives them: quiet by default. */
function stop(int $id, string $name, float $lon, array $o = []): array
{
    return array_merge(['id' => $id, 'name' => $name, 'lat' => 0.0, 'lon' => $lon, 'sports' => [], 'temp' => 10.0, 'code' => 0,
        'warning' => null, 'snow' => null, 'surf' => null, 'wind' => null, 'dive' => null, 'normal' => null, 'aqi' => null, 'swing' => 0, 'wet_by' => null], $o);
}

it('puts each place in the first leg whose rule it meets, west to east, empty legs left out', function () {
    $legs = LongWay::legs([
        stop(1, 'Chamonix', 6.9, ['sports' => ['snow']]), stop(2, 'Whistler', -122.9, ['sports' => ['snow', 'surf']]),
        stop(3, 'Tarifa', -87.4, ['sports' => ['kite']]), stop(4, 'Lisbon', -9.1), stop(5, 'Medellín', -75.6), stop(6, 'Tokyo', 139.7),
        stop(7, 'Cape Town', 18.4), stop(8, 'Bangkok', 100.5),
    ]);
    expect(array_keys($legs))->toBe(['mountains', 'coasts', 'americas', 'europe-africa', 'asia'])
        ->and(array_column($legs['mountains'], 'name'))->toBe(['Whistler', 'Chamonix'])
        ->and(array_column($legs['coasts'], 'name'))->toBe(['Tarifa'])
        ->and(array_column($legs['europe-africa'], 'name'))->toBe(['Lisbon', 'Cape Town'])
        ->and(array_column($legs['asia'], 'name'))->toBe(['Bangkok', 'Tokyo'])
        ->and(array_keys(LongWay::legs([stop(1, 'Oslo', 10.7)])))->toBe(['europe-africa']);
});

it('picks the one thing in the bible order', function () {
    $snow = ['sports' => ['snow'], 'snow' => ['fresh' => 15, 'coming' => 0, 'depth' => 0.3, 'by' => 'Sunday'], 'temp' => -3];
    $seen = [];
    // a warning beats the snow
    expect(LongWay::pick(stop(1, 'Crystal Mountain', -121, $snow + ['warning' => ['event' => 'Winter Storm Warning', 'until' => 'noon tomorrow']]), $seen)['text'])
        ->toBe('Crystal Mountain: a winter storm warning until noon tomorrow; minus 3 degrees.');
    // the snow beats the unusual cold; the first fresh snow is "of new snow", after that just centimetres
    expect(LongWay::pick(stop(1, 'Crystal Mountain', -121, $snow + ['normal' => ['mean' => 10, 'p10' => 5, 'p90' => 15]]), $seen)['text'])
        ->toBe('Crystal Mountain: 15 centimetres of new snow, minus 3 degrees.')
        ->and(LongWay::pick(stop(2, 'Stevens Pass', -121, $snow), $seen)['text'])->toBe('Stevens Pass: 15 centimetres, minus 3 degrees.');
    $coming = ['sports' => ['snow'], 'snow' => ['fresh' => 0, 'coming' => 12, 'depth' => 0, 'by' => 'Sunday']];
    expect(LongWay::pick(stop(3, 'Crested Butte', -107, $coming), $seen)['text'])->toBe('Crested Butte: 12 centimetres on the way by Sunday.')
        ->and(LongWay::pick(stop(4, 'Arapahoe Basin', -105, $coming), $seen)['text'])->toBe('Arapahoe Basin: 12 on the way.');
    expect(LongWay::pick(stop(5, 'Santa Cruz', -122, ['sports' => ['surf'], 'surf' => ['height' => 2.7, 'period' => 11.7, 'rate' => 'big']]))['text'])
        ->toBe('Santa Cruz: a 2.7 metre swell at 12 seconds; big.')
        ->and(LongWay::pick(stop(6, 'Tarifa', -87, ['sports' => ['kite'], 'wind' => ['lo' => 15, 'hi' => 16, 'from' => '3 pm', 'tomorrow' => false]]))['text'])
        ->toBe('Tarifa: 15 to 16 knots from 3 pm.')
        ->and(LongWay::pick(stop(7, 'Bonaire', -87, ['sports' => ['dive'], 'dive' => ['calm' => true, 'water' => 29]]))['text'])
        ->toBe('Bonaire: a calm sea, the water 29 degrees.');
    // unusual for the place, by a real margin; a small departure is not
    expect(LongWay::pick(stop(8, 'Manaus', -60, ['temp' => 38, 'normal' => ['mean' => 30, 'p10' => 26, 'p90' => 33]]))['text'])
        ->toBe('Manaus: 38 degrees, 8 above what is normal there.')
        ->and(LongWay::pick(stop(8, 'Manaus', -60, ['temp' => 34, 'normal' => ['mean' => 30, 'p10' => 26, 'p90' => 33]]))['quiet'])->toBeTrue()
        ->and(LongWay::pick(stop(9, 'Chongqing', 106, ['temp' => 14, 'code' => 45, 'aqi' => 130]))['text'])
        ->toBe('Chongqing: 14 and fog; the air is unhealthy for sensitive groups.');
    // otherwise the sky, and tomorrow only when it turns
    expect(LongWay::pick(stop(10, 'Oaxaca City', -96, ['temp' => 22]))['quiet'])->toBeTrue()
        ->and(LongWay::pick(stop(11, 'Lisbon', -9, ['temp' => 16, 'wet_by' => ['rain', 'evening']])))->toMatchArray(['quiet' => false, 'text' => 'Lisbon: 16 degrees, rain by evening.']);
});

it('bundles quiet places at the end of their leg, and says a leg of quiet places in one line', function () {
    $lines = LongWay::script([
        stop(1, 'Lisbon', -9.1, ['temp' => 16, 'wet_by' => ['rain', 'evening']]), stop(2, 'Oslo', 10.7, ['temp' => 2]), stop(3, 'Berlin', 13.4, ['temp' => 5]),
        stop(4, 'Kuala Lumpur', 101.7, ['temp' => 31]), stop(5, 'Tokyo', 139.7, ['temp' => 13]),
    ]);
    $texts = array_column($lines, 'text');
    expect($texts[0])->toBe('This is the long way round. Five places, two legs. First, Europe and Africa.')
        ->and($texts[1])->toBe('Lisbon: 16 degrees, rain by evening.')
        ->and($texts[2])->toBe('Elsewhere in Europe and Africa, nothing unusual: Oslo 2, Berlin 5.')
        ->and($texts[3])->toEndWith(' And on to Asia.')
        ->and($texts[4])->toBe('In Asia, nothing unusual: Kuala Lumpur 31, Tokyo 13.')
        ->and(end($texts))->toBe('Five places, one with something to say. That was the long way round.');
});

it('says bare mountains in one line', function () {
    $lines = LongWay::script([stop(1, 'Pucón', -71.9, ['sports' => ['snow'], 'snow' => ['fresh' => 0, 'coming' => 0, 'depth' => 0, 'by' => 'Monday']])]);
    expect($lines[1]['text'])->toBe('The mountains are bare; nothing to report.');
});

it('closes with the headline of the trip: a warning, then the biggest fresh snow, then a big swell, then the largest departure', function () {
    $snow = fn ($id, $n, $cm) => stop($id, $n, -121, ['sports' => ['snow'], 'snow' => ['fresh' => $cm, 'coming' => 0, 'depth' => 0.2, 'by' => 'Sunday']]);
    $close = fn (array $ps) => (fn ($l) => end($l)['text'])(LongWay::script($ps));
    expect($close([$snow(1, 'Whistler', 6), $snow(2, 'Crystal Mountain', 15), stop(3, 'Santa Cruz', -122, ['sports' => ['surf'], 'surf' => ['height' => 2.7, 'period' => 12, 'rate' => 'big']])]))
        ->toBe('Three places, three with something to say. The headline of the trip: Crystal Mountain, fifteen centimetres of new snow. That was the long way round.')
        ->and($close([$snow(1, 'Whistler', 6), stop(2, 'Oslo', 10, ['warning' => ['event' => 'Storm Warning', 'until' => null]])]))
        ->toContain('The headline of the trip: Oslo, a storm warning.')
        ->and($close([stop(3, 'Santa Cruz', -122, ['sports' => ['surf'], 'surf' => ['height' => 2.7, 'period' => 12, 'rate' => 'big']]),
            stop(4, 'Manaus', -60, ['temp' => 38, 'normal' => ['mean' => 30, 'p10' => 26, 'p90' => 33]])]))
        ->toContain('The headline of the trip: Santa Cruz, a 2.7 metre swell.')
        ->and($close([stop(4, 'Manaus', -60, ['temp' => 38, 'normal' => ['mean' => 30, 'p10' => 26, 'p90' => 33]])]))
        ->toContain('The headline of the trip: Manaus, eight degrees above normal.')
        ->and($close([stop(5, 'Oslo', 10)]))->toBe('One place, all of them quiet. That was the long way round.');
});

it('never says the same word between legs twice running', function () {
    $say = new Say;
    $last = null;
    foreach (range(1, 12) as $i) {
        $w = $say->pick(LongWay::ONWARD);
        expect($w)->not->toBe($last);
        $last = $w;
    }
});

it('has no sign-off per place: the open, a leg card between legs, one line a place, bundles at the end, one close', function () {
    $lines = LongWay::script([
        stop(1, 'Lisbon', -9.1, ['temp' => 16, 'wet_by' => ['rain', 'evening']]), stop(2, 'Oslo', 10.7, ['temp' => 2]),
        stop(4, 'Kuala Lumpur', 101.7, ['temp' => 31, 'aqi' => 160]), stop(5, 'Tokyo', 139.7, ['temp' => 13]),
    ]);
    expect(array_column($lines, 'kind'))->toBe(['open', 'place', 'bundle', 'leg', 'place', 'bundle', 'close']);
    foreach ($lines as $l) {
        if ($l['kind'] === 'place') {
            expect($l['text'])->not->toMatch("/That(?:'|’)s|That was/");
        }
    }
    expect(collect($lines)->filter(fn ($l) => str_contains($l['text'], 'That was the long way round'))->count())->toBe(1);
});

it('cues the pictures over the travelling map', function () {
    $cam = ['image' => 'https://cam.example/x.jpg', 'name' => null];
    expect(LongWay::cues(['kind' => 'place'], stop(1, 'Tarifa', -87, ['cam' => $cam])))->toBe([['show' => 'cam', 'from' => null]])
        ->and(LongWay::cues(['kind' => 'place'], stop(1, 'Tarifa', -87, ['cam' => null])))->toBe([['show' => 'now', 'from' => null]])
        ->and(LongWay::cues(['kind' => 'place'], stop(1, 'Tarifa', -87, ['temp' => null])))->toBe([['show' => 'map', 'from' => null]])
        ->and(LongWay::cues(['kind' => 'bundle']))->toBe([['show' => 'list', 'from' => null]])
        ->and(LongWay::cues(['kind' => 'leg']))->toBe([['show' => 'card', 'from' => null]])
        ->and(LongWay::cues(['kind' => 'open']))->toBe([['show' => 'card', 'from' => null]])
        ->and(LongWay::cues(['kind' => 'close']))->toBe([['show' => 'card', 'from' => null]]);
});
