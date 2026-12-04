<?php

use App\Services\Narrator;
use App\Support\Recordings;
use Illuminate\Support\Facades\Route;

/*
 * The shows' machine endpoints (the pages are in routes/web.php). Registered in bootstrap/app.php.
 *
 *   GET /shows.json   what the recorder records besides the News: the registry's series and the items to record
 */
Route::get('/shows.json', fn () => [
    'name' => config('newsroom.name'), 'news_series' => config('shows.shows.news.series'),   // the recorder names its folders with these
    'shows' => collect(config('shows.shows'))->map(fn ($s, $k) => ['key' => $k, 'title' => $s['title'], 'series' => $s['series'], 'keep' => $s['keep']])->values()->all(),
    'recordings' => collect(config('shows.recordings'))->map(fn ($s, $k) => ['key' => $k, 'title' => $s['title'], 'series' => $s['series'], 'keep' => $s['keep'], 'parts' => $s['parts']])->values()->all(),
    'items' => Recordings::all(),
    'volume' => (float) (Narrator::settings()['volume'] ?? 1),
]);
