<?php

use App\Models\Broadcast;
use Illuminate\Support\Facades\Storage;

// php artisan shows:export: one edition as a static site under a base path, with nothing that calls home

it('saves an edition as a static site under its base path', function () {
    $b = Broadcast::create(['show' => 'special', 'edition' => 'special', 'date' => '2026-12-03', 'status' => 'ready', 'seconds' => 2,
        'data' => ['title' => 'The tour', 'brand' => 'Open Newsroom'],
        'segments' => [['key' => 'a', 'title' => 'A', 'lines' => [['speaker' => 'anchor', 'name' => 'Avery Eyrie', 'role' => 'Anchor', 'text' => 'Hello.', 'audio' => '01.mp3', 'seconds' => 1,
            'visuals' => [['type' => 'image', 'image' => ['url' => "/broadcast/1/screen-today.png"], 'caption' => 'Today']]]]]]]);
    // where editions keep their sound (storage/app/broadcast/<id>), in a storage folder of its own
    $storage = app()->storagePath();
    app()->useStoragePath(sys_get_temp_dir().'/export-storage-'.uniqid());
    $media = storage_path("app/broadcast/{$b->id}");
    @mkdir($media, 0775, true);
    file_put_contents("{$media}/01.mp3", 'ID3');
    $dir = sys_get_temp_dir().'/export-'.uniqid();

    $this->artisan('shows:export', ['broadcast' => $b->id, 'dir' => $dir, '--base' => '/open-newsroom/tour/'])->assertSuccessful();

    $html = file_get_contents("{$dir}/index.html");
    preg_match('#<script data-page="app" type="application/json">(.*?)</script>#s', $html, $m);
    $page = json_decode($m[1], true);
    expect($page['url'])->toBe('/open-newsroom/tour/')
        ->and($page['props']['staticSite'])->toBeTrue()
        ->and($page['props']['name'])->toBe('Open Newsroom')
        ->and($page['props']['editions'])->toBe([])
        ->and($page['props']['hereLat'])->toBeNull()
        ->and($page['props']['broadcast']['segments'][0]['lines'][0]['url'])->toBe('/open-newsroom/tour/media/01.mp3')
        ->and($html)->toContain('<title>The tour</title>')
        ->and($html)->not->toMatch('#(?<!/open-newsroom/tour)/build/#')
        ->and(is_file("{$dir}/media/01.mp3"))->toBeTrue();
    // only this page's built files, each present, with their imports pointing under the base
    preg_match_all('#/open-newsroom/tour/build/(assets/[^"\']+\.js)#', $html, $js);
    expect($js[1])->not->toBeEmpty();
    foreach ($js[1] as $f) {
        expect(is_file("{$dir}/build/{$f}"))->toBeTrue();
    }
    expect(count(glob("{$dir}/build/assets/Admin-*.js")))->toBe(0);

    Storage::deleteDirectory("broadcast/{$b->id}");
    exec('rm -rf '.escapeshellarg($dir).' '.escapeshellarg(storage_path()));
    app()->useStoragePath($storage);
});

it('refuses a folder that is not empty, and a broadcast that is not ready', function () {
    $dir = sys_get_temp_dir().'/export-'.uniqid();
    mkdir($dir);
    touch("{$dir}/x");
    $b = Broadcast::create(['show' => 'special', 'edition' => 'special', 'date' => '2026-12-03', 'status' => 'ready', 'segments' => [], 'seconds' => 0]);
    $this->artisan('shows:export', ['broadcast' => $b->id, 'dir' => $dir])->assertFailed();
    $this->artisan('shows:export', ['broadcast' => 999, 'dir' => $dir.'-new'])->assertFailed();
    exec('rm -rf '.escapeshellarg($dir));
});
