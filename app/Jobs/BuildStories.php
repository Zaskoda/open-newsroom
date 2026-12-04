<?php

namespace App\Jobs;

use App\Models\FactCard;
use App\Models\StoryItem;
use App\Models\WikiEvent;
use App\Services\Stories;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Group new headlines into stories (code only, a few seconds). Wikipedia events get their fact card here too. */
class BuildStories implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 300;

    public int $uniqueFor = 21600;   // no second copy while one waits (the lock lifts when it runs); 6 h at most

    public function handle(Stories $stories): void
    {
        // group new items, then repair: an item that slipped into the wrong story pulls its near-duplicates in after it,
        // so each run keeps every story's largest connected group and detaches the rest (they regroup next run)
        $r = ['detached' => $stories->prune()];
        // Wikipedia's sentences are already careful, sourced summaries: they become cards as they are (no model needed)
        $story = StoryItem::where('item_type', 'wiki_event')->pluck('story_id', 'item_id');
        foreach (WikiEvent::where('date', '>=', now()->subDays(3)->toDateString())->get() as $w) {
            FactCard::updateOrCreate(['source_type' => 'wiki_event', 'source_id' => $w->id], [
                'story_id' => $story[$w->id] ?? null, 'summary' => $w->text, 'when' => $w->date->toDateString(), 'happened_on' => $w->date->toDateString(),
                'where' => null, 'who' => null, 'numbers' => null, 'says' => null, 'confidence' => 'reported',
                'url' => $w->sources[0]['url'] ?? null, 'source_name' => 'Wikipedia Current events'
                    .($w->sources ? ' (citing '.implode(', ', array_slice(array_column($w->sources, 'name'), 0, 3)).')' : ''),
                'model' => 'wikipedia',
            ]);
        }
        logger()->info('stories built', $r);
    }
}
