<?php

use App\Models\Location;
use App\Services\Narrator;
use App\Support\Home;


// How prompts and labels name home: from the home place, unless the pack words it its own way

beforeEach(fn () => config(['newsroom.home' => ['local' => null, 'region' => null, 'country' => null, 'area' => null, 'about' => null]]));

it('names home from the home place when the pack says nothing', function () {
    Location::create(['name' => 'Lisbon', 'region' => 'Lisbon', 'country' => 'PT', 'latitude' => 38.72, 'longitude' => -9.14,
        'timezone' => 'Europe/Lisbon', 'is_home' => true]);
    expect(Home::name())->toBe('Lisbon')->and(Home::local())->toBe('Lisbon')->and(Home::country())->toBe('Portugal')
        ->and(Home::about())->toBe('Lisbon, Portugal')->and(Home::area())->toBe('Lisbon')
        ->and(Narrator::slides()['local'])->toBe('Lisbon');
});

it('takes the pack\'s wording over the place', function () {
    Location::create(['name' => 'Sintra', 'region' => 'Lisbon', 'country' => 'PT', 'latitude' => 38.8, 'longitude' => -9.39,
        'timezone' => 'Europe/Lisbon', 'is_home' => true]);
    config(['newsroom.home.local' => 'Lisbon', 'newsroom.home.about' => 'Sintra, near Lisbon']);
    expect(Home::local())->toBe('Lisbon')->and(Home::about())->toBe('Sintra, near Lisbon')->and(Home::area())->toBe('Lisbon')
        ->and(Narrator::slides()['local'])->toBe('Lisbon');
});

it('still says something with no home place yet', function () {
    expect(Home::name())->toBe('home')->and(Home::about())->toBe('home')->and(Home::country())->toBe('');
});
