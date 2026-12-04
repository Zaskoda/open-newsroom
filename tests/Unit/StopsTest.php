<?php

use App\Support\Stops;

it('drops a pin only where there are coordinates', function () {
    expect(Stops::pin('Riverton', 20.97, -89.62, 27.4, 1))->toBe(['name' => 'Riverton', 'lat' => 20.97, 'lon' => -89.62, 'temp' => 27.4, 'code' => 1])
        ->and(Stops::pin('Nowhere', null, null))->toBeNull()
        ->and(Stops::place('place-1', 'Nowhere', null, null)['pins'])->toBe([]);
});

it('describes a place, a group and a card for the travelling map', function () {
    $p = Stops::place('place-4', 'Seattle', 47.6, -122.3, ['tz' => 'America/Los_Angeles', 'cam' => ['image' => 'x.jpg'], 'current' => ['temp' => 9, 'code' => 3],
        'notes' => ['Warning: Coastal Flood Advisory'], 'group' => 'coasts']);
    expect($p)->toMatchArray(['key' => 'place-4', 'kind' => 'place', 'label' => 'Seattle', 'group' => 'coasts', 'cam' => ['image' => 'x.jpg', 'name' => null],
        'notes' => ['Warning: Coastal Flood Advisory']])
        ->and($p['pins'][0])->toBe(['name' => 'Seattle', 'lat' => 47.6, 'lon' => -122.3, 'temp' => 9.0, 'code' => 3])
        ->and(Stops::place('p', 'X', 1, 2, ['cam' => ['image' => '']]))->not->toHaveKey('cam');
    $g = Stops::group('quiet-1-2', 'Nothing to report', [Stops::pin('A', 1, 2), null, Stops::pin('B', 3, 4)]);
    expect($g['kind'])->toBe('group')->and(array_column($g['pins'], 'name'))->toBe(['A', 'B']);
    expect(Stops::card('open', 'overview', 'The Rounds', 'Friday evening'))->toBe(['key' => 'open', 'kind' => 'overview', 'eyebrow' => 'The Rounds', 'title' => 'Friday evening', 'pins' => []]);
});
