<?php

namespace App\Jobs;

use App\Models\DailyDigest;
use App\Models\Location;
use App\Services\Analyst;
use App\Support\Activity;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * The long memory: a WEEKLY summary (Mondays, for the week before) written from that week's daily
 * summaries, and a MONTHLY one (on the 1st, for the month before) written from its weekly summaries.
 * Kept forever (DailyDigest kinds 'weekly' and 'monthly', dated the first day of the period).
 */
class PeriodSummary implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 1800;

    public int $uniqueFor = 21600;   // no second copy while one waits (the lock lifts when it runs); 6 h at most

    public function __construct(public string $period = 'weekly', public ?string $start = null)
    {
        $this->onQueue('llm-bulk');
    }

    public function uniqueId(): string
    {
        return "period-{$this->period}";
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
        $now = CarbonImmutable::now($tz);
        [$from, $to, $source, $label] = $this->period === 'monthly'
            ? [($s = $this->start ? CarbonImmutable::parse($this->start, $tz) : $now->subMonthNoOverflow()->startOfMonth()), $s->endOfMonth(), 'weekly', $s->format('F Y')]
            : [($s = $this->start ? CarbonImmutable::parse($this->start, $tz) : $now->subWeek()->startOfWeek()), $s->endOfWeek(), 'public', 'the week of '.$s->format('F j, Y')];
        // a monthly summary reads the weeklies that start in the month (or the dailies if there are none yet)
        $parts = DailyDigest::where('kind', $source)->whereBetween('date', [$from->toDateString(), $to->toDateString()])->orderBy('date')->get();
        if ($parts->isEmpty() && $source === 'weekly') {
            $parts = DailyDigest::where('kind', 'public')->whereBetween('date', [$from->toDateString(), $to->toDateString()])->orderBy('date')->get();
        }
        if ($parts->isEmpty()) {
            return;
        }
        Activity::start('llm', ucfirst($this->period).' summary', $label);
        try {
            $text = $parts->map(fn ($d) => '### '.$d->date->format('D M j')."\n".mb_strimwidth($d->content, 0, $source === 'weekly' ? 2500 : 1400, '…'))->implode("\n\n");
            $r = $llm->ask("summary.{$this->period}",
                "You write the {$this->period} summary for a personal world-monitoring dashboard, from the summaries below (one per "
                .($source === 'weekly' ? 'week' : 'day').'). Markdown, 250-400 words: a one-line headline (starting "# "), a paragraph on '
                .'the biggest development of the period, "## What changed" (what began, escalated, ended or faded), "## Threads to follow" '
                .'(what is still open), and "## Closer to home" ('.\App\Support\Home::join(\App\Support\Home::local(), \App\Support\Home::region(), \App\Support\Home::country()).'). Only use what the summaries say; keep names and '
                .'numbers exactly; say which day something happened when it matters. No preamble.',
                "PERIOD: {$label}\n\n{$text}", 900, null, 0.2);
            DailyDigest::put($from->toDateString(), $this->period, trim($r['content']), ['model' => $r['model'], 'from' => $from->toDateString(),
                'to' => $to->toDateString(), 'parts' => $parts->count(), 'generated_at' => now()->toIso8601String()]);
        } finally {
            Activity::finish('llm', "{$this->period} summary for {$label}");
        }
    }
}
