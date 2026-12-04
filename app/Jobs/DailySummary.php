<?php

namespace App\Jobs;

use App\Models\DailyDigest;
use App\Models\Location;
use App\Services\Analyst;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Layer 2 of the daily digest: the PUBLIC daily summary.
 *
 * Reads Qwen's reference notes for the last 7 days (today's in full, earlier days
 * condensed to their storylines and trends) and the public summaries already written
 * for those earlier days, then writes today's summary with the emphasis on trends and
 * connections across the news. Re-running replaces today's summary.
 */
class DailySummary implements ShouldQueue
{
    use Queueable;


    public int $timeout = 1800;

    public function __construct()
    {
        $this->onQueue('llm-bulk');   // long work: runs when no quick model job (checks, translation, narration) is waiting
    }

    /** Can go back in line while the analyst is unreachable (up to ~1 h), but one real error ends it. */
    public int $tries = 20;

    public int $maxExceptions = 1;

    /** Never too late; held back while the analyst is unreachable (retried). See Middleware\Fresh. */
    public function middleware(): array
    {
        return [new \App\Jobs\Middleware\Fresh(null, true)];
    }

    public function handle(Analyst $llm): void
    {
        $tz = Location::where('is_home', true)->value('timezone') ?? 'UTC';
        $date = now($tz)->toDateString();
        $today = $llm->memory('daily_notes', $date);   // the analyst's private notes
        if (! $today) {
            return;   // nothing to summarise yet
        }
        $t0 = microtime(true);

        $earlier = '';
        $from = now($tz)->subDays(6)->toDateString();
        $notesByDay = collect($llm->memories('daily_notes', ['since' => $from, 'before' => $date, 'limit' => 7]))->keyBy('key');
        $publicByDay = DailyDigest::where('kind', 'public')->where('date', '<', $date)->where('date', '>=', $from)->get()
            ->keyBy(fn ($d) => $d->date->toDateString());
        $days = $notesByDay->keys()->merge($publicByDay->keys())->unique()->sortDesc();
        foreach ($days as $day) {
            $notes = $notesByDay[$day] ?? null;
            $public = $publicByDay[$day] ?? null;
            $earlier .= "\n### {$day}\n";
            if ($notes) {
                $earlier .= "Notes: ".DailyNotes::section($notes['content'], 'Main storylines', 700)
                    ."\nTrends: ".DailyNotes::section($notes['content'], 'Trends', 350)."\n";
            }
            if ($public) {
                $earlier .= 'Published summary: '.mb_strimwidth($public->content, 0, 500, '…')."\n";
            }
        }

        $r = $llm->ask('daily.summary',
            'You write the public daily summary for a personal world-monitoring dashboard. You get your own private notes for '
            .'today (most important) and condensed notes and published summaries from the previous days. Write today\'s summary '
            .'in Markdown, 250-400 words, with: a one-line headline (starting "# "), a short paragraph on the biggest story of the '
            .'day, "## What connects today\'s news" (links between stories), "## Trends this week" (what has been building, '
            .'fading or repeating across days; say "for the third day" etc. when true), and "## Closer to home" ('.\App\Support\Home::local().', weather, '
            .'anything local) in one or two sentences. If your notes list developments under "Your topics", mention them. '
            .'Anything from the notes\' Attention section is what people bet on or look up, not fact: say so if you use it.  Be clear and calm, no hype, no invented facts. Only say one thing caused '
            .'another if your notes say so explicitly; otherwise just say they happened together. Keep names and numbers exactly '
            .'as in the notes. Do not repeat the earlier '
            .'summaries; write what is new or has changed.',
            "TODAY ({$date}) — YOUR NOTES:\n".$today['content']."\n\nEARLIER DAYS:".($earlier ?: "\n(none yet)"),
            900, null, 0.2);

        DailyDigest::put($date, 'public', trim($r['content']), [
            'model' => $r['model'], 'days_used' => $days->count() + 1, 'seconds' => round(microtime(true) - $t0),
            'generated_at' => now()->toIso8601String(),
        ]);
    }
}
