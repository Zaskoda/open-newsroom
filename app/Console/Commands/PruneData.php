<?php

namespace App\Console\Commands;

use App\Models\Event;
use App\Models\FactCard;
use App\Models\Headline;
use App\Models\Metric;
use App\Models\Story;
use App\Models\StoryItem;
use App\Models\Summary;
use App\Services\Analyst;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Delete old rows so the databases stay small (daily). Retention is in config/engine.php; Wikipedia
 * events and the daily, weekly and monthly summaries are kept forever. Also asks the analyst to trim its own.
 */
class PruneData extends Command
{
    protected $signature = 'feeds:prune';

    protected $description = 'Delete data older than the retention settings in config/engine.php';

    public function handle(): int
    {
        $r = config('engine.retention');
        $old = fn (int $days) => now()->subDays($days);
        $stories = Story::where('last_seen_at', '<', $old($r['stories']))->pluck('id');
        $counts = [
            'events' => Event::where('occurred_at', '<', $old($r['events']))->delete(),
            'headlines' => Headline::where('published_at', '<', $old($r['headlines']))->where('source_key', '!=', 'wiki_current')->delete(),
            'metrics' => Metric::where('observed_at', '<', $old($r['metrics']))->delete(),
            'summaries' => Summary::where('created_at', '<', $old($r['summaries']))->delete(),
            'log_entries' => DB::table('log_entries')->where('created_at', '<', $old($r['log_entries']))->delete(),
            'fact_cards' => FactCard::where('created_at', '<', $old($r['fact_cards']))->where('source_type', '!=', 'wiki_event')->delete(),
            'articles' => \App\Models\Article::where('created_at', '<', $old($r['articles']))->delete(),
            'story_facts' => \App\Models\StoryFact::where('created_at', '<', $old($r['story_facts']))->delete(),
            // a story's links to headlines go with the headlines; old stories go whole
            'story_items' => StoryItem::where('item_type', 'headline')->whereNotIn('item_id', Headline::select('id'))->delete()
                + StoryItem::whereIn('story_id', $stories)->delete(),
            'story_fact_cards' => FactCard::whereIn('story_id', $stories)->delete(),
            'stories' => Story::whereIn('id', $stories)->delete(),
            'asks' => DB::table('asks')->where('created_at', '<', $old($r['asks']))->delete(),
        ];
        $counts['metrics_thinned'] = $this->thin(now()->subHours(48));
        if (\App\Support\Sql::driver() === 'sqlite' && DB::transactionLevel() === 0) {
            DB::statement('PRAGMA wal_checkpoint(TRUNCATE)');   // fold the WAL file back into the database
        }
        foreach ($counts as $table => $n) {
            $this->line("  $table: deleted $n");
        }
        try {
            foreach (app(Analyst::class)->prune() as $table => $n) {
                $this->line("  analyst $table: deleted $n");
            }
        } catch (\Throwable $e) {
            $this->warn('  analyst: '.$e->getMessage());
        }

        return self::SUCCESS;
    }

    /**
     * Readings older than $before keep one value per hour (the hour's average): minute-level streams (solar wind,
     * buoys) stay detailed for 48 hours, then hourly, so the time-series store stays in the tens of megabytes.
     * Returns how many rows went.
     */
    private function thin(\DateTimeInterface $before): int
    {
        $cut = $before->format('Y-m-d H:i:s');
        $hour = \App\Support\Sql::hour('observed_at');
        // each stream's hours with more than one reading: replaced by one reading, their average, at the hour
        $groups = DB::table('metrics')->where('observed_at', '<', $cut)
            ->selectRaw("source_key, name, location_id, {$hour} as h, avg(value) as v")
            ->groupByRaw("source_key, name, location_id, {$hour}")->havingRaw('count(*) > 1')->get();

        return DB::transaction(function () use ($groups) {
            $gone = 0;
            foreach ($groups as $g) {
                $from = date('Y-m-d H:00:00', strtotime((string) $g->h));
                $gone += DB::table('metrics')->where('source_key', $g->source_key)->where('name', $g->name)
                    ->when($g->location_id === null, fn ($q) => $q->whereNull('location_id'), fn ($q) => $q->where('location_id', $g->location_id))
                    ->where('observed_at', '>=', $from)->where('observed_at', '<', date('Y-m-d H:i:s', strtotime($from) + 3600))->delete();
                DB::table('metrics')->insert(['source_key' => $g->source_key, 'name' => $g->name, 'location_id' => $g->location_id, 'value' => $g->v, 'observed_at' => $from]);
                $gone--;
            }

            return $gone;
        });
    }
}
