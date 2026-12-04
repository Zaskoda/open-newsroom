<?php

use App\Models\Setting;
use Illuminate\Support\Facades\Schedule;

/*
 * The schedule lives in config/engine.php ('schedule'), so the admin page can show the
 * same list with countdowns. A long-running `php artisan schedule:work` (systemd service
 * the scheduler container) checks it every minute.
 *
 *   php artisan schedule:list      see what runs when
 *
 * Everything that crawls or uses the model only runs while the system is ON (admin page).
 * Turned off, the dashboard still shows the existing data; nothing new is fetched or generated.
 */
$on = fn () => Setting::systemOn();

foreach (config('engine.schedule') as $key => $s) {
    if (! empty($s['off'])) {
        continue;   // switched off in the config (e.g. On the Hour): not scheduled at all
    }
    if (! empty($s['needs']) && ! config($s['needs'])) {
        continue;   // an optional part that is not set up (Archon's tasks without ARCHON_URL)
    }
    $event = isset($s['job'])
        ? Schedule::job(new $s['job'](...($s['args'] ?? [])))     // model work goes onto the `llm` queue (one worker)
        : Schedule::command($s['command']);
    $event->cron($s['cron'])->name($key);
    if (isset($s['timezone'])) {
        $event->timezone(\App\Support\Home::zone($s['timezone']));   // 'home': the newsroom's own
    }
    if ($key === 'feeds' || $key === 'publish') {
        $event->withoutOverlapping(10)->runInBackground();
    }
    if (empty($s['always'])) {
        $event->when($on);
    }
}
