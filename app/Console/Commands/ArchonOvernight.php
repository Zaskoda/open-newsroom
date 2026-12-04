<?php

namespace App\Console\Commands;

use App\Models\Broadcast;
use App\Models\Location;
use App\Models\Setting;
use App\Models\Source;
use App\Models\Story;
use App\Support\Notify;
use App\Support\Health;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The facts Archon's morning report is made from (07:20 at Here): ONE quiet message (ambient, an event, no key) whose
 * text is compact JSON. The shape is in docs/ARCHON.md; Archon turns it into
 * three spoken sentences. The window runs from the last report (at most 26 hours back) to now.
 *
 *   php artisan archon:overnight --dry    print the JSON, send nothing, remember nothing
 */
class ArchonOvernight extends Command
{
    protected $signature = 'archon:overnight {--dry : print it, send nothing}';

    protected $description = 'Send Archon the overnight facts for its morning report (one quiet message)';

    public function handle(): int
    {
        $now = now()->getTimestamp();
        $last = (int) Setting::get('archon_overnight_at', 0);
        $from = max($last ?: $now - 86400, $now - 26 * 3600);
        $facts = self::facts($from, $now);
        $text = json_encode($facts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (strlen($text) > 600) {   // Archon keeps 600 characters of a message's text
            unset($facts['failed_names']);
            $text = json_encode($facts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        if ($this->option('dry')) {
            $this->line($text);

            return self::SUCCESS;
        }
        Notify::send(['level' => 'ambient', 'kind' => 'event', 'title' => 'Overnight facts', 'text' => $text]);
        Setting::put('archon_overnight_at', $now);

        return self::SUCCESS;
    }

    /** The facts from $from to $to (Unix seconds). */
    public static function facts(int $from, int $to): array
    {
        $tz = \App\Support\Home::tz();
        $after = Health::c('missed_after') * 60;
        $s = Setting::get('health', []);
        $s = is_array($s) ? $s : [];
        $fromC = Carbon::createFromTimestamp($from);
        $toC = Carbon::createFromTimestamp($to);

        // editions due in the window (judged missed_after minutes after their time, as health:check does)
        $broadcasts = Broadcast::where('show', 'news')->where('date', '>=', Carbon::createFromTimestamp($from - 86400, $tz)->toDateString())->get();
        $rows = $broadcasts->map(fn ($b) => ['edition' => $b->edition, 'date' => $b->date->toDateString(), 'status' => $b->status, 'created' => $b->created_at->getTimestamp()])->all();
        $ed = ['expected' => [], 'ready' => [], 'late' => [], 'failed' => [], 'missed' => [], 'producing' => []];
        foreach (Health::slots(Broadcast::EDITIONS, $tz, $from - $after, $to - $after) as $slot) {
            if ($slot['at'] <= $from - $after) {
                continue;
            }
            $ed['expected'][] = $slot['edition'];
            $result = Health::outcome($slot, $rows, $to);
            if ($result === 'ready') {
                $ed['ready'][] = $slot['edition'];
                $first = $broadcasts->first(fn ($b) => $b->edition === $slot['edition'] && $b->date->toDateString() === $slot['date'] && $b->status === 'ready');
                if ($first && $first->created_at->getTimestamp() > $slot['at'] + $after) {
                    $ed['late'][] = $slot['edition'];
                }
            } else {
                $ed[$result === 'none' ? 'missed' : $result][] = $slot['edition'];
            }
        }
        if (! $ed['producing']) {
            unset($ed['producing']);
        }

        $failed = DB::table('failed_jobs')->whereBetween('failed_at', [$fromC, $toC])->pluck('payload')
            ->map(fn ($p) => class_basename(json_decode($p, true)['displayName'] ?? 'job'));
        $model = $s['model'] ?? $s['gwen'] ?? [];
        $voice = $s['voice'] ?? [];

        return [
            'v' => 1,
            'from' => Carbon::createFromTimestamp($from, $tz)->toIso8601String(),
            'to' => Carbon::createFromTimestamp($to, $tz)->toIso8601String(),
            'on' => Setting::systemOn(),
            'editions' => $ed,
            'shows' => (object) Broadcast::where('status', 'ready')->whereBetween('created_at', [$fromC, $toC])->pluck('show')->countBy()->all(),
            'shows_failed' => (object) Broadcast::where('status', 'failed')->whereBetween('created_at', [$fromC, $toC])->pluck('show')->countBy()->all(),
            'stories' => Story::whereBetween('written_at', [$fromC, $toC])->count(),
            'jobs_failed' => $failed->count(),
            'failed_names' => $failed->countBy()->sortDesc()->take(4)->all() ?: (object) [],
            'jobs_dropped' => Health::droppedBetween($from, $to),
            'feeds_failing' => Source::where('enabled', true)->where('consecutive_failures', '>', 0)->count(),
            'feeds_failing_day' => count($s['feeds']['down'] ?? []),
            'model_down_min' => Health::overlap($model['spells'] ?? [], $model['down_since'] ?? null, $from, $to),
            'model_down_now' => (bool) ($model['raised'] ?? false),
            'voice_down_min' => Health::overlap($voice['spells'] ?? [], ($voice['raised'] ?? false) ? $voice['since'] : null, $from, $to),
            'queue_behind' => $s['queue']['level'] ?? null,
        ];
    }
}
