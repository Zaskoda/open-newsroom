<?php

namespace App\Jobs;

use App\Services\Analyst;
use App\Services\Scopes;
use App\Services\StoryGraph;
use App\Support\Activity;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * The model's part of scopes and the graph (the code part is `stories:scopes`, which queues this): a few narrow
 * questions per run, each budgeted in config. (1) `stories.scope`: one sentence for what a story is about and short
 * phrases for what is inside and outside it, for stories first confirmed with evidence or widened since (Scopes::ask).
 * (2) `stories.bears`: does one story bear on another that shares an actor or place, citing one numbered fact of each
 * (StoryGraph::bears). On llm-bulk with Fresh, like WriteStories: dropped when stale, the analyst is away, or shed.
 */
class ScopeStories implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 900;

    public int $uniqueFor = 3600;

    public function __construct()
    {
        $this->onQueue('llm-bulk');
    }

    public function middleware(): array
    {
        return [new Middleware\Fresh(40, false)];
    }

    public function handle(Analyst $llm, Scopes $scopes, StoryGraph $graph): void
    {
        $due = $scopes->due(config('engine.stories.scope.per_run'));
        $pairs = $graph->bearsCandidates(config('engine.stories.graph.bears_per_run'));
        if ($due->isEmpty() && ! $pairs) {
            return;
        }
        Activity::start('llm', 'Story scopes', "{$due->count()} scopes to write, ".count($pairs).' possible connections');
        $written = $found = 0;
        try {
            $written = $scopes->ask($llm);
            $found = $graph->bears($llm);
        } finally {
            Activity::finish('llm', "{$written} scopes written, {$found} connections found");
        }
    }
}
