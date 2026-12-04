<?php

namespace App\Jobs;

use App\Models\Headline;
use App\Services\Analyst;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use App\Support\Activity;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Translate non-English headlines to English with the local model, in batches.
 * Answers come back as numbered lines and are matched by number; anything that
 * doesn't parse just stays untranslated and is retried in the next batch.
 */
class TranslateHeadlines implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public int $uniqueFor = 21600;   // no second copy while one waits (the lock lifts when it runs); 6 h at most

    public function __construct(public int $batch = 20)
    {
        $this->onQueue('llm');
    }

    /** Waits at most 30 min in line; skipped while the analyst is unreachable. See Middleware\Fresh. */
    public function middleware(): array
    {
        return [new \App\Jobs\Middleware\Fresh(30, false)];
    }

    public function handle(Analyst $llm): void
    {
        Activity::start('llm', 'Translating local headlines', null);
        $__summary = null;
        try {
            $rows = Headline::where('language', '!=', 'en')->whereNull('title_en')
                ->where('published_at', '>=', now()->subDays(2))
                ->orderByDesc('published_at')->limit($this->batch)->get();
            if ($rows->isEmpty()) {
                $__summary = 'nothing to translate';

                return;
            }
            Activity::step('llm', "{$rows->count()} headlines", 0.1);
            $numbered = $rows->values()->map(fn ($h, $i) => ($i + 1).'. '.$h->title)->implode("\n");
            // Numbered lines in, numbered lines out (works with any model; Gemma would "think" forever
            // under a JSON-schema constraint on this llama.cpp build).
            $r = $llm->ask('translate', 
                'Translate each numbered news headline into natural English. Keep names of people and places as they are '
                .'('.\App\Support\Home::join(\App\Support\Home::local(), \App\Support\Home::region()).', …). Answer with exactly one line per headline, in the form "N. translation", and nothing else.',
                $numbered, 45 * $rows->count());
            $out = [];
            foreach (preg_split('/\R/', $r['content']) as $line) {
                if (preg_match('/^\s*(\d+)[.)]\s*(.+)$/u', $line, $m)) {
                    $out[(int) $m[1] - 1] = trim($m[2], " \"*");
                }
            }
            foreach ($rows->values() as $i => $h) {
                if (! empty($out[$i])) {
                    $h->update(['title_en' => mb_substr(trim($out[$i]), 0, 250)]);
                }
            }
            $__summary = count($out).' translated';
        } finally {
            Activity::finish('llm', $__summary);
        }
    }
}
