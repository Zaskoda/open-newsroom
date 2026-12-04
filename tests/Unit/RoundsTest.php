<?php

use App\Support\PlaceReports;

/** A place's facts as PlaceReports::facts() gives them, quiet by default. */
function place(int $id, string $name, array $o = []): array
{
    return array_merge(['id' => $id, 'name' => $name, 'label' => $name, 'here' => false, 'temp' => 20.0, 'code' => 0, 'humidity' => 50, 'wind' => 4,
        'today' => ['max' => 22, 'min' => 12], 'tomorrow' => ['max' => 23, 'min' => 13], 'wet_by' => null, 'frost' => false, 'warnings' => [], 'notes' => []], $o);
}

it('opens with the number of places and how many have something to say', function () {
    $plan = PlaceReports::plan([place(1, 'Millbrook', ['here' => true]), place(2, 'Denver', ['notes' => [['text' => 'A winter weather advisory is out until noon.', 'item' => 'x']]]),
        place(3, 'Austin')], 'Friday', 'evening', true);
    expect($plan[0]['kind'])->toBe('open')
        ->and($plan[0]['text'])->toBeIn(['These are the rounds for Friday evening. Three places; one has something to say.',
            'Friday evening, and the rounds. Three places, one with news of their own.']);
});

it('says a quiet edition when nobody has anything', function () {
    $plan = PlaceReports::plan([place(1, 'Millbrook'), place(2, 'Austin')], 'Monday', 'morning', false, 'rounds');
    expect($plan[0]['text'])->toBe('Monday morning, and the rounds. Two places, and a quiet morning at all of them.')
        ->and($plan[0]['open'])->toBe('and');   // never the same open two editions running
});

it('joins quiet places in a row into one line, never Here, and keeps a lone quiet place whole', function () {
    $plan = PlaceReports::plan([
        place(1, 'Millbrook', ['here' => true, 'label' => 'Millbrook and Riverton', 'temp' => 25, 'code' => 3]),
        place(2, 'Dallas', ['temp' => 14]), place(3, 'Austin', ['temp' => 17]), place(4, 'Phoenix', ['temp' => 19]),
        place(5, 'Denver', ['temp' => 3, 'tomorrow' => ['max' => 14, 'min' => -2], 'today' => ['max' => 22, 'min' => 5], 'wet_by' => ['snow', 'evening']]),
        place(6, 'Seattle', ['temp' => 8, 'code' => 63]),
    ], 'Friday', 'evening', true);
    $texts = array_column($plan, 'text');
    expect($plan[1]['kind'])->toBe('place')
        ->and($texts[1])->toBe('Millbrook and Riverton: 25 degrees and overcast. Much the same tomorrow.')
        ->and($plan[2]['kind'])->toBe('quiet')
        ->and($plan[2]['ids'])->toBe([2, 3, 4])
        ->and($texts[2])->toBe('Dallas, Austin and Phoenix: clear, 14 to 19 degrees, nothing to report.')
        ->and($texts[3])->toBe('Denver: 3 degrees and clear. Tomorrow is 8 degrees colder, with snow by evening.')
        ->and($texts[4])->toBe('Seattle: 8 degrees and rain. Much the same tomorrow.')
        ->and(end($plan)['text'])->toBe('Those were the rounds. Stay for the long way round.');
});

it('closes without the long way round except in the evening', function () {
    $plan = PlaceReports::plan([place(1, 'A')], 'Friday', 'morning', false);
    expect(end($plan)['text'])->toBe('Those were the rounds.');
});

it('says two joined places as a pair of temperatures', function () {
    expect(PlaceReports::joined([place(1, 'San Francisco', ['temp' => 15]), place(2, 'Los Angeles', ['temp' => 19, 'code' => 1])]))
        ->toBe('San Francisco and Los Angeles: clear, 15 and 19 degrees, nothing to report.');
});

it('uses a feel-word only when the numbers say so', function () {
    expect(PlaceReports::now(place(1, 'Lakeside', ['temp' => 27, 'humidity' => 80, 'code' => 2])))->toBe('Lakeside: 27 degrees and humid, partly cloudy.')
        ->and(PlaceReports::now(place(1, 'New York', ['temp' => 9, 'wind' => 18, 'code' => 3])))->toBe('New York: 9 degrees and windy, overcast.')
        ->and(PlaceReports::now(place(1, 'Oslo', ['temp' => 2, 'wind' => 9])))->toBe('Oslo: 2 degrees and raw, clear.')
        ->and(PlaceReports::now(place(1, 'Austin', ['temp' => -1])))->toBe('Austin: minus 1 degree and clear.');
});

it('says a warning shared with the place before it in a few words', function () {
    $w = ['warnings' => [['event' => 'Winter Weather Advisory', 'until' => null]], 'notes' => [['text' => 'A winter weather advisory is out until noon.', 'item' => 'x']]];
    $plan = PlaceReports::plan([place(1, 'Denver', $w), place(2, 'Boulder', $w + ['temp' => 2])], 'Friday', 'evening', false);
    expect($plan[2]['text'])->toBe('Boulder shares that advisory. 2 degrees now.');
});

it('lists the third beat after the first two', function () {
    $plan = PlaceReports::plan([place(1, 'Philadelphia', ['notes' => [['text' => 'A coastal flood warning is out until 8 pm.', 'item' => 'x'],
        ['text' => 'The sea is rough: waves of 2.6 metres.', 'item' => 'y']]])], 'Friday', 'evening', false);
    expect($plan[1]['notes'])->toBe('A coastal flood warning is out until 8 pm. The sea is rough: waves of 2.6 metres.');
});

it('has no anchor and no sign-off: one open, the places, one close, each said by a host', function () {
    $plan = PlaceReports::plan([place(1, 'Millbrook', ['here' => true]), place(2, 'Denver', ['notes' => [['text' => 'A winter weather advisory is out until noon.', 'item' => 'x']]]),
        place(3, 'Seattle', ['temp' => 8, 'code' => 63])], 'Friday', 'evening', false);
    expect(array_column($plan, 'kind'))->toBe(['open', 'place', 'place', 'place', 'close']);
    foreach ($plan as $e) {
        expect($e['text'].' '.($e['notes'] ?? ''))->not->toMatch("/\\bThat(?:'|’)s\\b/")->not->toMatch('/\bThat was\b/');
    }
    expect(collect($plan)->where('kind', 'close')->count())->toBe(1);
});

it('cues the pictures over the map in the order they are spoken about', function () {
    $cam = ['image' => 'https://cam.example/x.jpg', 'name' => 'Main St'];
    $days = [['t' => 1, 'max' => 22, 'min' => 12, 'code' => 0], ['t' => 2, 'max' => 14, 'min' => 4, 'code' => 3]];
    $denver = place(5, 'Denver', ['cam' => $cam, 'days' => $days, 'today' => ['max' => 22, 'min' => 12], 'tomorrow' => ['max' => 14, 'min' => 4],
        'notes' => [['text' => 'A winter weather advisory is out until noon.', 'item' => 'Warning: Winter Weather Advisory']]]);
    $austin = place(3, 'Austin', ['days' => $days, 'here' => true]);   // Here always has its own report
    $plan = PlaceReports::plan([$austin, $denver, place(7, 'Phoenix'), place(8, 'Dallas')], 'Friday', 'evening', false);

    // a place with a webcam: the webcam with "now", the days from "Tomorrow …", the notable things on their own line
    $c = PlaceReports::cues($plan[2], $denver);
    expect($c['text'])->toBe([['show' => 'cam', 'from' => null], ['show' => 'days', 'from' => 'Tomorrow is 8 degrees colder.']])
        ->and($c['notes'])->toBe([['show' => 'notes', 'from' => null]])
        ->and($plan[2]['text'])->toContain('Tomorrow is 8 degrees colder.');
    // no webcam: the reading instead; no change tomorrow: the days still come with "Much the same tomorrow."
    expect(PlaceReports::cues($plan[1], $austin))->toBe(['text' => [['show' => 'now', 'from' => null], ['show' => 'days', 'from' => 'Much the same tomorrow.']], 'notes' => null]);
    // a joined line: its list; the open and the close: their card
    expect($plan[3]['kind'])->toBe('quiet')
        ->and(PlaceReports::cues($plan[3])['text'])->toBe([['show' => 'list', 'from' => null]])
        ->and(PlaceReports::cues($plan[0])['text'])->toBe([['show' => 'card', 'from' => null]])
        ->and(PlaceReports::cues(end($plan))['text'])->toBe([['show' => 'card', 'from' => null]]);
    // no reading, no webcam, no days: the map alone
    expect(PlaceReports::cues(['kind' => 'place', 'notes' => null], place(9, 'Nowhere', ['temp' => null]))['text'])->toBe([['show' => 'map', 'from' => null]]);
});

it('cues a shared warning with its words', function () {
    $w = ['warnings' => [['event' => 'Winter Weather Advisory', 'until' => null]], 'notes' => [['text' => 'A winter weather advisory is out until noon.', 'item' => 'x']]];
    $boulder = place(2, 'Boulder', $w + ['temp' => 2]);
    $plan = PlaceReports::plan([place(1, 'Denver', $w), $boulder], 'Friday', 'evening', false);
    $c = PlaceReports::cues($plan[2], $boulder)['text'];
    expect($c)->toBe([['show' => 'notes', 'from' => null], ['show' => 'now', 'from' => '2 degrees now.']])
        ->and($plan[2]['text'])->toContain($c[1]['from']);
});
