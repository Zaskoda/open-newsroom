<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\ShowsController;
use App\Http\Controllers\StudioController;
use Illuminate\Support\Facades\Route;

Route::get('/', [DashboardController::class, 'today'])->name('today');
Route::redirect('/overview', '/');           // retired: the old dashboard (Today replaces it)
Route::get('/search', [DashboardController::class, 'search'])->name('search');
Route::redirect('/news', '/stories');        // retired: the headline lists (Stories replace them)
Route::get('/hazards', [DashboardController::class, 'hazards'])->name('hazards');
Route::get('/space', [DashboardController::class, 'space'])->name('space');
Route::get('/markets', [DashboardController::class, 'markets'])->name('markets');
Route::get('/ask', [\App\Http\Controllers\AskController::class, 'index'])->name('ask');
Route::post('/ask', [\App\Http\Controllers\AskController::class, 'store'])->name('ask.store');
Route::get('/here', [DashboardController::class, 'here'])->name('here');
Route::post('/here/{location}', [DashboardController::class, 'setHere'])->name('here.set');
Route::get('/interests', [DashboardController::class, 'interests'])->name('interests');
Route::get('/claims', [DashboardController::class, 'claims'])->name('claims');
Route::get('/pulse', [DashboardController::class, 'pulse'])->name('pulse');
Route::get('/cyber', [DashboardController::class, 'cyber'])->name('cyber');
Route::get('/watches', [DashboardController::class, 'watches'])->name('watches');
Route::get('/map', [DashboardController::class, 'map'])->name('map');
Route::get('/sea', [DashboardController::class, 'sea'])->name('sea');
Route::get('/air', [DashboardController::class, 'air'])->name('air');
Route::get('/mesh', [DashboardController::class, 'mesh'])->name('mesh');
Route::get('/planet', [DashboardController::class, 'planet'])->name('planet');
Route::get('/supply', [DashboardController::class, 'supply'])->name('supply');
Route::get('/travel', [DashboardController::class, 'travel'])->name('travel');
Route::get('/reports', [DashboardController::class, 'reports'])->name('reports');
Route::get('/stories', [DashboardController::class, 'stories'])->name('stories');
Route::get('/monitor', [DashboardController::class, 'monitor'])->name('monitor');
Route::get('/stories/{story}', [DashboardController::class, 'story'])->name('story');
Route::get('/locations', [DashboardController::class, 'locations'])->name('locations');
Route::get('/locations/{location}', [DashboardController::class, 'location'])->name('location');
Route::get('/status', [DashboardController::class, 'status'])->name('status');
Route::get('/kiosk', [DashboardController::class, 'kiosk'])->name('kiosk');           // rotating full-screen views for a wall display
Route::get('/kiosk/log', [DashboardController::class, 'kioskLog'])->name('kiosk.log'); // live situation log (second kiosk)
Route::get('/kiosk/broadcast', [DashboardController::class, 'kioskBroadcast'])->name('kiosk.broadcast'); // the news programme (third kiosk)
Route::get('/briefing', [DashboardController::class, 'briefing'])->name('briefing');
// Shows (docs/PLAN-NAVIGATION.md Phase 1): every programme has a list, a read view and a player. The screen (an
// unattended loop of the newest news edition) is /screens/broadcast; /kiosk/broadcast above stays the same page,
// because the recorder (recorder/record.mjs) and the kiosk's bookmarks open it.
Route::get('/shows', [ShowsController::class, 'index'])->name('shows');
Route::get('/shows/demo/{type?}', [ShowsController::class, 'demo'])->name('shows.demo');   // the new pictures on fixtures (local, or ?demo=1)
Route::get('/shows/{broadcast}', [ShowsController::class, 'show'])->whereNumber('broadcast')->name('shows.show');
Route::get('/shows/{broadcast}/watch', [ShowsController::class, 'watch'])->whereNumber('broadcast')->name('shows.watch');
Route::get('/broadcasts', fn () => redirect('/shows'));   // the name the navigation plan used first
Route::get('/screens/broadcast', [DashboardController::class, 'kioskBroadcast'])->name('screens.broadcast');
// Studio (how it looks and sounds): galleries beside Cast and Backdrops
Route::get('/studio/faces', [StudioController::class, 'faces'])->name('studio.faces');
Route::get('/studio/voices', [StudioController::class, 'voices'])->name('studio.voices');
// for the video recorder (recorder/): the recent finished editions, their voice files and stories
// the backdrop chooser's misses (topics with no place yet): tallied, to decide which place to draw next
Route::post('/broadcast/misses', function (\Illuminate\Http\Request $r) {
    $key = implode(',', array_slice(array_map('strval', (array) $r->input('topics', [])), 0, 4)) ?: '(none)';
    $t = \App\Models\Setting::get('backdrop_misses', []);
    $t[$key] = ['n' => ($t[$key]['n'] ?? 0) + 1, 'speaker' => (string) $r->input('speaker'), 'last' => now()->toIso8601String()];
    \App\Models\Setting::put('backdrop_misses', array_slice($t, -200, null, true));

    return response()->noContent();
})->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
Route::get('/admin/backdrops', fn () => \Inertia\Inertia::render('BackdropGallery'))->name('backdrops');
Route::get('/broadcasts.json', function (\Illuminate\Http\Request $request) {
    // ?id=N: that one broadcast, any show (the recorder's --special); otherwise the latest news editions
    $q = $request->integer('id') ? \App\Models\Broadcast::whereKey($request->integer('id')) : \App\Models\Broadcast::where('show', 'news');

    return $q->where('status', 'ready')->latest('id')->limit(15)->get()->map(function ($b) {
        $p = $b->present();
        $lines = collect($p['segments'])->flatMap(fn ($s) => $s['lines']);

        return ['id' => $b->id, 'edition' => $b->edition, 'date' => $p['date'], 'produced' => $p['produced'], 'seconds' => $p['seconds'],
            'audio' => $lines->pluck('url')->values()->all(),
            'stories' => $lines->filter(fn ($l) => ! empty($l['story_id']) && ! empty($l['chyron']))->pluck('chyron')->unique()->values()->all(),
            // the narration volume the kiosks play at (Admin): the recording uses the same, so the video sounds like the browser
            'volume' => (float) (\App\Services\Narrator::settings()['volume'] ?? 1)];
    })->all();
});
// The anchor says the real time at the start of an edition: voiced when it plays, in the anchor's own voice. Only this
// one sentence shape ("It's 7:42 in the evening."), so it can't be used to voice anything else.
Route::get('/broadcast/say', function (\Illuminate\Http\Request $r) {
    $text = (string) $r->query('text');
    abort_unless(preg_match("/^It's (noon|midnight|\\d{1,2}(:\\d{2}| o'clock) (in the (morning|afternoon|evening)|at night))\\.$/", $text), 422);
    $people = collect(\App\Support\Cast::people());
    $p = $people->firstWhere('name', (string) $r->query('name')) ?? $people->firstWhere('shift', 'main');
    [$mp3] = app(\App\Services\Narrator::class)->speak($text, $p['voice'], $p['speaker'] ?? null, (float) $p['speed']);

    return response($mp3, 200, ['Content-Type' => 'audio/mpeg', 'Cache-Control' => 'no-store']);
});
Route::get('/broadcast/{broadcast}/{file}', function (\App\Models\Broadcast $broadcast, string $file) {
    $p = storage_path("app/broadcast/{$broadcast->id}/{$file}");
    // the lines' audio, and a special's screen images (Commands\ProduceSpecial copies them in beside the audio)
    abort_unless((preg_match('/^\d{2}\.mp3$/', $file) || preg_match('/^screen-[a-z0-9-]+\.(png|jpg|webp)$/', $file)) && is_file($p), 404);
    $type = str_ends_with($file, '.mp3') ? 'audio/mpeg' : (str_ends_with($file, '.png') ? 'image/png' : (str_ends_with($file, '.jpg') ? 'image/jpeg' : 'image/webp'));

    return response()->file($p, ['Content-Type' => $type, 'Cache-Control' => 'public, max-age=31536000, immutable']);
})->name('broadcast.audio');
Route::get('/daily', [DashboardController::class, 'daily'])->name('daily');

// Admin panel: no login (home network only); with ADMIN_ALLOW set, only those addresses (Middleware\AdminOnly)
Route::middleware(\App\Http\Middleware\AdminOnly::class)->group(function () {
    Route::get('/admin', [AdminController::class, 'index'])->name('admin');
    Route::post('/admin/system', [AdminController::class, 'system'])->name('admin.system');
    Route::post('/admin/daily', [AdminController::class, 'daily'])->name('admin.daily');
    Route::post('/admin/check', [AdminController::class, 'check'])->name('admin.check');
    Route::post('/admin/poll', [AdminController::class, 'poll'])->name('admin.poll');
    Route::post('/admin/topics', [AdminController::class, 'topics'])->name('admin.topics');
    Route::post('/admin/routing', [AdminController::class, 'routing'])->name('admin.routing');
    Route::post('/admin/narration', [AdminController::class, 'narration'])->name('admin.narration');
    Route::post('/admin/bulletin', [AdminController::class, 'bulletin'])->name('admin.bulletin');
    Route::get('/cast', [AdminController::class, 'cast'])->name('cast');
    Route::post('/admin/cast/{key}', [AdminController::class, 'saveCast'])->name('cast.save');
    Route::post('/admin/cast/{key}/avatars', [AdminController::class, 'saveAvatars'])->name('cast.avatars');
    Route::post('/admin/cast/{key}/voice', [AdminController::class, 'swapVoice'])->name('cast.voice');
    Route::post('/admin/stories/{story}/reporter', [AdminController::class, 'follow'])->name('cast.follow');
    Route::get('/admin/narration/preview', [AdminController::class, 'voicePreview'])->name('admin.narration.preview');
    Route::post('/admin/narration/unmute', [AdminController::class, 'unmuteKiosks'])->name('admin.narration.unmute');
    Route::post('/admin/broadcast', [AdminController::class, 'broadcast'])->name('admin.broadcast');
    Route::post('/admin/gears', [AdminController::class, 'gears'])->name('admin.gears');
    Route::post('/admin/narration/run', [AdminController::class, 'narrateNow'])->name('admin.narration.run');
    // the review page (piece 5): modes, advice to accept or reject, merges to undo, failed checks, scopes
    Route::get('/review', [ReviewController::class, 'index'])->name('review');
    Route::post('/review/mode', [ReviewController::class, 'mode'])->name('review.mode');
    Route::post('/review/advice/bulk', [ReviewController::class, 'bulk'])->name('review.bulk');
    Route::post('/review/advice/{advice}/accept', [ReviewController::class, 'accept'])->name('review.accept');
    Route::post('/review/advice/{advice}/reject', [ReviewController::class, 'reject'])->name('review.reject');
    Route::post('/review/merges/{story}/undo', [ReviewController::class, 'undo'])->name('review.undo');
    Route::post('/review/merges/{story}/apart', [ReviewController::class, 'apart'])->name('review.apart');
    Route::post('/stories/{story}/scope', [ReviewController::class, 'scope'])->name('story.scope');
});
// the published view data, for a public/remote viewer (display data only: no admin data or secrets)
Route::get('/published/public.sqlite', function () {
    abort_unless(is_file($p = config('engine.publish.path')), 404);

    return response()->file($p, ['Content-Type' => 'application/vnd.sqlite3', 'Cache-Control' => 'no-cache']);
})->name('published.sqlite');
// kiosk narration audio (MP3s live in storage/app/narration; names change with every new line, so cache forever)
Route::get('/narration/{file}', function (string $file) {
    abort_unless(preg_match('/^[a-z]+-[A-Za-z0-9]{8}\.mp3$/', $file) && \App\Services\Narrator::disk()->exists($file), 404);

    return response()->file(\App\Services\Narrator::disk()->path($file), ['Content-Type' => 'audio/mpeg', 'Cache-Control' => 'public, max-age=31536000, immutable']);
})->name('narration.audio');
