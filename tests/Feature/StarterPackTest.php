<?php

use App\Models\Source;
use Illuminate\Support\Facades\Http;

// The starter pack (packs/starter): a dozen-odd general sources, six on, the rest shipped off

function starterSources(): array
{
    return (require base_path('packs/starter/pack.php'))['engine']['sources'];
}

it('defines every source with a real feed type, a name, a category and an interval', function () {
    $s = starterSources();
    expect(count($s))->toBeGreaterThanOrEqual(12);
    foreach ($s as $key => $d) {
        expect(class_exists($d['class']))->toBeTrue("{$key}: {$d['class']}")
            ->and($d['name'] ?? null)->not->toBeEmpty()
            ->and($d['category'] ?? null)->not->toBeEmpty()
            ->and($d['poll_minutes'] ?? 0)->toBeGreaterThan(0)
            ->and(isset($d['url']) || isset($d['symbols']))->toBeTrue($key);
    }
    expect(array_keys(array_filter($s, fn ($d) => empty($d['off']))))->toBe(['wiki_current', 'wikipedia', 'rss_bbc', 'rss_guardian', 'usgs_quakes', 'weather']);
});

it('starts the spares switched off on a fresh install, and leaves an owner\'s choice alone', function () {
    config(['engine.sources' => starterSources()]);
    Source::create(['key' => 'rss_npr', 'name' => 'NPR World', 'category' => 'news', 'poll_minutes' => 10, 'enabled' => true]);   // the owner turned it on
    Http::fake(fn () => Http::response('', 200));
    $this->artisan('feeds:poll', ['source' => 'none'])->assertSuccessful();   // syncs the rows, polls nothing

    $on = Source::pluck('enabled', 'key');
    expect($on['rss_bbc'])->toBeTrue()->and($on['weather'])->toBeTrue()
        ->and($on['hackernews'])->toBeFalse()->and($on['markets'])->toBeFalse()
        ->and($on['rss_npr'])->toBeTrue();
});

it('names the newsroom Open Newsroom and needs nothing personal', function () {
    $pack = require base_path('packs/starter/pack.php');
    expect($pack['newsroom']['name'])->toBe('Open Newsroom');
    $text = file_get_contents(base_path('packs/starter/pack.php')).file_get_contents(base_path('packs/starter/sources.php'));
    $terms = base_path('scripts/private-terms');   // the words that must not go public (kept privately, not shipped)
    if (is_file($terms)) {
        expect($text)->not->toMatch('/'.trim(file_get_contents($terms)).'/i');
    }
});

it('lists its sources on a fresh install, before any has been fetched', function () {
    config(['engine.sources' => starterSources()]);
    \App\Support\Sources::flush();
    $this->artisan('sources')->expectsOutputToContain('wiki_current')->assertSuccessful();
});
