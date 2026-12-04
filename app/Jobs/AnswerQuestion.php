<?php

namespace App\Jobs;

use App\Models\Ask;
use App\Services\Analyst;
use App\Services\AskContext;
use App\Support\Activity;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Str;
use Throwable;

/** Answers one question from the Ask page (queued with the other AI work; can take a few minutes). */
class AnswerQuestion implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 1500;

    public function __construct(public int $askId)
    {
        $this->onQueue('llm');
    }

    /** Can go back in line while the analyst is unreachable (up to ~1 h), but one real error ends it. */
    public int $tries = 20;

    public int $maxExceptions = 1;

    /** Never too late; held back while the analyst is unreachable (retried). See Middleware\Fresh. */
    public function middleware(): array
    {
        return [new \App\Jobs\Middleware\Fresh(null, true)];
    }

    public function handle(Analyst $analyst, AskContext $builder): void
    {
        $ask = Ask::find($this->askId);
        if (! $ask || $ask->status === 'done') {
            return;
        }
        $ask->update(['status' => 'thinking']);
        Activity::start('llm', 'Answering a question', Str::limit($ask->question, 60));
        $t0 = microtime(true);
        try {
            $context = $builder->build($ask->question);
            $history = Ask::where('conversation', $ask->conversation)->where('id', '<', $ask->id)->where('status', 'done')
                ->orderByDesc('id')->limit(3)->get()->reverse()
                ->map(fn ($a) => "Q: {$a->question}\nA: ".Str::limit($a->answer, 700))->implode("\n\n");
            $r = $analyst->ask('ask',
                'You are the analyst behind '.config('newsroom.name').', a personal world-monitoring dashboard for a reader in '
                .\App\Support\Home::about().'. Answer the reader\'s question using the CONTEXT below, which is what the dashboard knows right now. '
                .'Be direct and concise (a short paragraph or a few bullets; Markdown is fine). Name sources and dates when you use a '
                .'headline. Keep the kinds of information apart: news is reported by outlets, OFFICIAL is what governments say, '
                .'ATTENTION is beliefs and curiosity (not facts), TRACKED CLAIMS are unverified. If the context does not contain the '
                .'answer, say so plainly and say what the dashboard does know that is closest; never make things up.',
                "CONTEXT\n=======\n{$context}\n\n".($history ? "EARLIER IN THIS CONVERSATION\n============================\n{$history}\n\n" : '')
                ."QUESTION\n========\n{$ask->question}",
                700, null, 0.3);
            $ask->update(['status' => 'done', 'answer' => trim($r['content']), 'context' => $context, 'model' => $r['model'],
                'seconds' => round(microtime(true) - $t0, 1)]);
            Activity::finish('llm', 'answered in '.round(microtime(true) - $t0).'s');
        } catch (Throwable $e) {
            $ask->update(['status' => 'failed', 'answer' => 'Sorry, that failed: '.Str::limit($e->getMessage(), 200), 'seconds' => round(microtime(true) - $t0, 1)]);
            Activity::finish('llm', 'failed');
        }
    }
}
