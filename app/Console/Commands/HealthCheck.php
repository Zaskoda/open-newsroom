<?php

namespace App\Console\Commands;

use App\Jobs\ProduceBroadcast;
use App\Models\Broadcast;
use App\Models\Location;
use App\Models\Setting;
use App\Models\Snapshot;
use App\Models\Source;
use App\Services\Analyst;
use App\Services\Narrator;
use App\Support\Notify;
use App\Support\Health;
use App\Support\Hourly;
use App\Support\Say;
use App\Watches\Rules\OfficialWarnings;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The newsroom watching itself, every 5 minutes: gathers what Support\Health decides on (no model calls; a few queries,
 * the analyst's /up and the voice studio's voice list), sends a notice of what changed, remembers the state in the setting
 * `health`. See docs/ARCHON.md, "Notices".
 *
 *   php artisan health:check --dry     print what it would send and produce; send nothing, remember nothing
 *   php artisan health:check --state   print the remembered state
 */
class HealthCheck extends Command
{
    protected $signature = 'health:check {--dry : print what would be sent; send, produce and remember nothing} {--state : print the remembered state}';

    protected $description = 'Check the language model, the queue, the editions, the feeds, the voice studio and warnings at Here; send notices';

    public function handle(): int
    {
        $s = Setting::get('health', []);
        $s = is_array($s) ? $s : [];
        if ($this->option('state')) {
            $this->line(json_encode($s, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }
        $now = now()->getTimestamp();
        $dry = (bool) $this->option('dry');
        $tz = \App\Support\Home::tz();
        $on = Setting::systemOn();
        $send = [];
        $late = [];
        $run = function (string $what, callable $check) use (&$s, &$send) {
            try {
                $r = $check($s);
                $s = $r[0];
                array_push($send, ...$r[1]);

                return $r;
            } catch (Throwable $e) {
                report($e);   // a check that cannot run says nothing
                $this->warn("{$what}: ".$e->getMessage());

                return null;
            }
        };

        $model = $on ? Analyst::reachable() : null;
        $r = $run('editions', fn ($s) => Health::editions($s, [
            'tz' => $tz, 'editions' => Broadcast::EDITIONS, 'on' => $on, 'model' => (bool) $model, 'busy' => $this->producing(),
            'broadcasts' => $this->broadcasts($tz)], $now));
        $late = $r[2] ?? [];
        if ($on) {
            $run('model', fn ($s) => Health::model($s, (bool) $model, $now));
            $run('queue', fn ($s) => Health::queue($s, ...$this->queue($now)));
            $run('failed', fn ($s) => Health::failed($s, $this->failures($s['failed']['seen'] ?? null), $now));
            $run('feeds', fn ($s) => Health::feeds($s, $this->sources(), $now, \App\Models\Setting::systemOn()));
            // the categories' history is a bigger query: every 30 minutes; not in the hour after the system was off (nothing was fetched)
            if ($now - ($s['quiet_at'] ?? 0) >= 1800 && ($s['editions']['off_until'] ?? 0) < $now - 3600) {
                $run('quiet', fn ($s) => Health::quiet($s, Health::quietCategories($this->categoryTimes($now), $now), []));
                $s['quiet_at'] = $now;
            }
            $run('voice', fn ($s) => Health::voice($s, $this->voiceOk(), $now));
            $run('warnings', fn ($s) => Health::warnings($s, $this->warnings($tz), $now));
        }

        $quiet = ! config('engine.health.notices', true);
        foreach ($send as $m) {
            if ($dry || $quiet || $this->output->isVerbose()) {
                $this->line(($dry ? 'would send ' : ($quiet ? 'not sent (HEALTH_NOTICES=false) ' : 'send ')).json_encode(array_filter($m, fn ($v) => $v !== null), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            }
            if (! $dry && ! $quiet) {
                Notify::send($m);
            }
        }
        foreach ($late as $edition) {
            $this->line(($dry ? 'would produce' : 'producing')." the ".\App\Models\Broadcast::named($edition)." edition late");
            $dry || ProduceBroadcast::dispatch($edition);
        }
        if ($dry) {
            $this->line($send || $late ? '(dry run: nothing sent, produced or remembered)' : 'nothing to say');
        } else {
            Setting::put('health', $s);
        }

        return self::SUCCESS;
    }

    /** The news editions of the last three days: [edition, date, status, created]. */
    private function broadcasts(string $tz): array
    {
        return Broadcast::where('show', 'news')->where('date', '>=', now($tz)->subDays(2)->toDateString())->get()
            ->map(fn ($b) => ['edition' => $b->edition, 'date' => $b->date->toDateString(), 'status' => $b->status, 'created' => $b->created_at->getTimestamp()])->all();
    }

    /** Is an edition being produced now, or waiting in the queue? */
    private function producing(): bool
    {
        return Broadcast::where('show', 'news')->where('status', 'producing')->where('created_at', '>=', now()->subMinutes(Health::c('stuck_after')))->exists()
            || DB::table('jobs')->where('payload', 'like', '%ProduceBroadcast%')->exists();
    }

    /** [minutes the oldest llm/default job has waited (null: none), minutes since the worker's last sign of life (null: never seen)]. */
    private function queue(int $now): array
    {
        $oldest = DB::table('jobs')->whereIn('queue', ['llm', 'default'])->whereNull('reserved_at')->min('available_at');
        $beat = Cache::get('health:queue:beat');

        return [$oldest ? max(0, intdiv($now - (int) $oldest, 60)) : null, $beat ? max(0, intdiv($now - (int) $beat, 60)) : null, $now];
    }

    /** Failed jobs since $seen: [[name, at]] (none on the first run: older failures are not news). */
    private function failures(?int $seen): array
    {
        if ($seen === null) {
            return [];
        }

        return DB::table('failed_jobs')->where('failed_at', '>', Carbon::createFromTimestamp($seen))->orderBy('failed_at')->get(['payload', 'failed_at'])
            ->map(fn ($j) => [class_basename(json_decode($j->payload, true)['displayName'] ?? 'a job'), Carbon::parse($j->failed_at)->getTimestamp()])->all();
    }

    private function sources(): array
    {
        $config = \App\Support\Sources::all();

        return Source::where('enabled', true)->get()->filter(fn ($x) => isset($config[$x->key]))->map(fn ($x) => [
            'key' => $x->key, 'name' => $config[$x->key]['name'] ?? $x->name, 'failures' => (int) $x->consecutive_failures,
            'last_success' => $x->last_success_at?->getTimestamp(), 'created' => $x->created_at?->getTimestamp() ?? now()->getTimestamp(),
            'polled' => $x->last_polled_at?->getTimestamp()])->values()->all();
    }

    /** category => ascending timestamps of the headlines stored in the last 7 days. */
    private function categoryTimes(int $now): array
    {
        $out = [];
        $rows = DB::table('headlines')->join('sources', 'sources.key', '=', 'headlines.source_key')
            ->where('headlines.created_at', '>=', Carbon::createFromTimestamp($now - 7 * 86400))
            ->where('sources.enabled', true)->orderBy('headlines.created_at')->get(['sources.category', 'headlines.created_at']);
        foreach ($rows as $r) {
            $out[$r->category][] = Carbon::parse($r->created_at)->getTimestamp();
        }

        return $out;
    }

    /** The voice studio answers its voice list, and voicing has not failed several times in a row (else a short test line). */
    private function voiceOk(): bool
    {
        // a voice studio answers its voice list (other providers: only the failure count and the test line below)
        if (in_array('studio', (array) config('newsroom.speech.providers', []), true)) {
            $url = rtrim((string) (config('newsroom.speech.studio.url') ?: config('engine.narration.tts_url')), '/');
            try {
                if (! Http::timeout(5)->connectTimeout(3)->get("{$url}/api/voices")->successful()) {
                    return false;
                }
            } catch (Throwable) {
                return false;
            }
        }
        if ((int) Cache::get('health:voice:fails', 0) < Health::c('voice_speak_failures')) {
            return true;
        }
        try {
            app(Narrator::class)->speak('Test.');   // resets the count when it works

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /** Official warnings (moderate or worse) at Here and the places in health.here_also, ready for Health::warnings(). */
    private function warnings(string $tz): array
    {
        $places = Location::where('is_home', true)->orWhereIn('name', Health::c('here_also') ?? [])->get()->keyBy('id');
        $raw = collect(Snapshot::get('warnings', 'active')?->data ?? [])->keyBy('id');
        $out = [];
        foreach (Hourly::activeWarnings() as $k => $w) {
            $loc = $places[$w['location_id']] ?? null;
            if (! $loc || $w['level'] < 2) {
                continue;
            }
            $a = $raw[$w['id']] ?? [];
            $now = now($loc->timezone ?: $tz);
            $until = $w['expires'] ? ' until '.Say::until(Carbon::parse($w['expires']), $now) : '';
            $event = mb_strtolower($w['event']);
            $out[$k] = ['id' => $w['id'], 'level' => (int) $w['level'], 'place' => $loc->name, 'here' => (bool) $loc->is_home,
                'text' => ucfirst(Say::a($event))." is out for {$loc->name}{$until}.", 'end' => "The {$event} for {$loc->name} has ended",
                'detail' => $a['headline'] ?? null, 'url' => Notify::link("/locations/{$loc->id}"),
                'tropical' => Health::tropical(implode(' ', [$w['event'], $a['event'] ?? '', $a['headline'] ?? ''])),
                'spoken' => OfficialWarnings::levelFor($loc->layer === 'here', (int) $w['level']) === 'urgent'];
        }

        return $out;
    }
}
