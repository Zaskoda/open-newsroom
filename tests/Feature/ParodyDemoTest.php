<?php

use App\Models\Story;
use Database\Seeders\ParodySeeder;

it('seeds the Good News stories, and seeding again replaces them', function () {
    $this->seed(ParodySeeder::class);
    $this->seed(ParodySeeder::class);

    expect(Story::where('model', 'parody')->count())->toBe(15)
        ->and(Story::whereNotNull('reporter')->whereNotNull('last_aired_at')->count())->toBeGreaterThan(4);
});

it('plays the parody edition in the demo player', function () {
    $this->get('/shows/demo/play-parody?demo=1')->assertOk()
        ->assertInertia(fn ($p) => $p->component('KioskBroadcast')->where('broadcast.title', 'The Good News Special'));
});
