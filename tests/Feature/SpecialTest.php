<?php

use App\Models\Broadcast;
use App\Services\Narrator;
use Illuminate\Support\Facades\Storage;

// php artisan shows:special: a fixed script becomes a ready edition, voiced line by line, with its screens beside the audio

function specialScript(array $over = []): string
{
    $s = array_merge(['title' => 'A test special', 'brand' => 'Open Newsroom', 'dressed' => '2026-04-21', 'cast' => ['anchor' => 'avery', 'one' => 'octavia'], 'segments' => [
        ['key' => 'open', 'lines' => [['speaker' => 'anchor', 'text' => 'Hello. Octavia Inkwell.', 'mood' => 'warm', 'screen' => 'brand']]],
        ['key' => 'one', 'lines' => [['speaker' => 'one', 'text' => 'Thanks, Avery. It starts with sources.', 'screen' => 'today', 'chyron' => 'Sources']]],
    ]], $over);
    $f = tempnam(sys_get_temp_dir(), 'special').'.json';
    file_put_contents($f, json_encode($s));

    return $f;
}

beforeEach(function () {
    $this->mock(Narrator::class, fn ($m) => $m->shouldReceive('speak')->andReturn(["ID3fake", 2.5]));
});

afterEach(fn () => Broadcast::where('show', 'special')->pluck('id')->each(fn ($id) => Storage::deleteDirectory("broadcast/{$id}")));

it('produces a special from a script, with its screen copied in beside the audio', function () {
    $dir = sys_get_temp_dir().'/screens-'.uniqid();
    mkdir($dir);
    file_put_contents("{$dir}/today.png", 'png');

    $this->artisan('shows:special', ['file' => specialScript(), '--screens' => $dir])->assertSuccessful();

    $b = Broadcast::where('show', 'special')->latest('id')->first();
    expect($b->status)->toBe('ready')
        ->and($b->title())->toBe('A test special')
        ->and($b->segments)->toHaveCount(2)
        ->and($b->segments[0]['lines'][0]['visuals'][0])->toBe(['type' => 'brand', 'name' => 'Open Newsroom'])
        ->and($b->present()['brand'])->toBe('Open Newsroom')
        ->and($b->present()['dressed'])->toBe('2026-04-21')
        ->and($b->segments[0]['lines'][0]['mood'])->toBe('warm')
        ->and($b->segments[0]['lines'][0]['name'])->toBe('Avery Eyrie')
        ->and($b->segments[1]['lines'][0]['visuals'][0]['image']['url'])->toBe("/broadcast/{$b->id}/screen-today.png")
        ->and($b->segments[1]['lines'][0]['audio'])->toBe('02.mp3');
    expect(is_file(storage_path("app/broadcast/{$b->id}/screen-today.png")))->toBeTrue();

    $this->get("/broadcast/{$b->id}/screen-today.png")->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->get("/broadcast/{$b->id}/../../.env")->assertNotFound();
});

it('falls back to the brand card when a screen image is missing', function () {
    $this->artisan('shows:special', ['file' => specialScript()])->assertSuccessful();
    expect(Broadcast::latest('id')->first()->segments[1]['lines'][0]['visuals'][0]['type'])->toBe('brand');
});

it('refuses a script with someone not in the cast', function () {
    $this->artisan('shows:special', ['file' => specialScript(['cast' => ['anchor' => 'nobody']])])->assertFailed();
    $this->artisan('shows:special', ['file' => '/nonexistent.json'])->assertFailed();
});

it('gives the recorder one broadcast of any show by id', function () {
    $this->artisan('shows:special', ['file' => specialScript()])->assertSuccessful();
    $b = Broadcast::where('show', 'special')->latest('id')->first();
    $this->getJson("/broadcasts.json?id={$b->id}")->assertOk()->assertJsonPath('0.id', $b->id)->assertJsonPath('0.audio.1', "/broadcast/{$b->id}/02.mp3");
    $this->getJson('/broadcasts.json')->assertOk()->assertJsonCount(0);   // the plain list is the news only
});
