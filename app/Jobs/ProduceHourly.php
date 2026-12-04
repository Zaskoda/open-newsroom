<?php

namespace App\Jobs;

use App\Models\Broadcast;
use App\Models\Location;
use App\Models\Setting;
use App\Services\Narrator;
use App\Support\Cast;
use App\Support\Hourly;
use App\Support\ShowVoices;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * On the Hour (docs/SHOWS-BIBLE.md): every hour at minute 0 (config/engine.php schedule 'hourly'), what changed
 * since the last one (Support/Hourly), read by the shift's presenter. Nothing changed: no episode at all. Never the
 * analyst: data and voices only, so it cannot fall behind. Keeps the newest config('shows.shows.hourly.keep').
 *
 *   ProduceHourly::dispatchSync()
 */
class ProduceHourly implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public int $tries = 1;

    public int $uniqueFor = 3000;

    public function __construct()
    {
        $this->onQueue('default');
    }

    public function uniqueId(): string
    {
        return 'hourly-'.now()->format('YmdH');
    }

    public function handle(Narrator $narrator): void
    {
        $tz = \App\Support\Home::tz();
        $until = now();
        $last = Broadcast::where('show', 'hourly')->where('status', 'ready')->latest('id')->first()?->created_at;
        $since = max($last ?? $until->copy()->subHour(), $until->copy()->subMinutes(90));
        // the warnings active at the last check, kept even when no episode was made
        $state = Setting::get('hourly_warnings');
        $items = Hourly::rank(Hourly::changes($since, $until, is_array($state) ? $state : null), Hourly::said($until));
        Setting::put('hourly_warnings', Hourly::activeWarnings());
        if (! $items) {
            return;   // nothing changed: no episode
        }

        $at = $until->copy()->tz($tz);
        $b = Broadcast::create(['show' => 'hourly', 'edition' => $at->format('H').'h', 'date' => $at->toDateString()]);
        try {
            $person = Cast::people()[Hourly::presenter($at->hour)] ?? collect(Cast::people())->firstWhere('shift', 'main');
            $title = config('shows.shows.hourly.title', 'On the Hour');
            $speakers = ['host' => $person + ['avatar' => Cast::pickAvatar($person), 'role' => $title]];
            $count = count($items);
            $clock = ['type' => 'hour', 'hour' => $at->format('H:00'), 'count' => $count];
            $lines = [];
            foreach (Hourly::script($items, $at) as $l) {
                $it = $l['item'];
                $visual = $it ? array_filter(['type' => 'hour-item', 'n' => $l['n'], 'of' => $count, 'kind' => $it['kind'], 'title' => $it['text'],
                    'image' => $it['image'] ?? null, 'figure' => $it['figure'] ?? null, 'pin' => $it['pin'] ?? null], fn ($v) => $v !== null) : $clock;
                $lines[] = ShowVoices::line('host', $l['text'], $it ? "{$l['n']} of {$count}" : $title, [$visual],
                    ['kicker' => $title.' · '.$at->format('g a'), 'mood' => $it && $it['rank'] <= 2 ? 'concerned' : 'level', 'story_id' => $it['story_id'] ?? null]);
            }
            $segments = [['key' => 'hour', 'title' => $title, 'lines' => $lines]];
            // overnight (the overnight edition's hours) the pace is the calm one
            $total = ShowVoices::record($b, $segments, $speakers, $narrator, $at->hour < 5 ? 0.94 : 1.0);
            $b->update(['segments' => $segments, 'seconds' => $total, 'status' => 'ready', 'model' => 'data',
                'data' => ['said' => array_column($items, 'key'), 'since' => $since->toIso8601String(), 'until' => $until->toIso8601String(), 'count' => $count]]);
            ShowVoices::prune('hourly', (int) config('shows.shows.hourly.keep', 72));
        } catch (Throwable $e) {
            $b->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 2000)]);
            \App\Support\Notify::failed(config('shows.shows.hourly.title', 'On the Hour'), $e->getMessage());
            throw $e;
        }
    }
}
