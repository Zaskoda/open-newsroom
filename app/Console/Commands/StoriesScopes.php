<?php

namespace App\Console\Commands;

use App\Jobs\ScopeStories;
use App\Models\Setting;
use App\Models\Story;
use App\Models\StoryItem;
use App\Models\StoryScope;
use App\Services\Scopes;
use App\Services\StoryGraph;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 *   php artisan stories:scopes              every 10 minutes by schedule: scopes brought up to date by code, strays flagged,
 *                                           and the model's part queued (at most every `model_minutes`, only while ON)
 *   php artisan stories:scopes --dry        print what it would do, write nothing (not even advice)
 *   php artisan stories:scopes --story=ID   one story's scope, and how each of its headlines scores against it
 *   php artisan stories:scopes --replay=F   re-decide real "would attach" suggestions with today's rules: F is a JSON of
 *                                           {now, scopes: [story_scopes rows], attach_samples: [{detail: {story_id,
 *                                           headline, score, reasons}}], entities_top: [{norm, n}], release: [...]};
 *                                           no database needed. --all prints every sample, not only a sample of each.
 *
 * In advise mode (the default, engine.stories.scope.mode) strays are only recorded in `advice`; see Services\Scopes.
 */
class StoriesScopes extends Command
{
    protected $signature = 'stories:scopes {--dry} {--story= : show one story\'s scope and its headlines\' scores}
        {--replay= : a JSON of real suggestions to decide again with today\'s rules} {--all : with --replay, print every sample}';

    protected $description = 'Bring story scopes up to date, flag headlines outside them, and queue the model\'s part (scope sentences, connections)';

    public function handle(Scopes $scopes): int
    {
        if ($id = $this->option('story')) {
            return $this->show($scopes, (int) $id);
        }
        if ($file = $this->option('replay')) {
            return $this->replay($scopes, $file);
        }
        $r = $scopes->run((bool) $this->option('dry'));
        foreach ($r['lines'] as $l) {
            $this->line('  '.$l);
        }
        $this->info(sprintf('%s: %d stories · scopes built %d (new %d) · strays %d (released %d) · suspect scopes %d',
            $r['mode'], $r['stories'], $r['built'], $r['created'], $r['strays'], $r['released'], $r['suspect']));
        if (! $this->option('dry')) {
            Cache::forget('story_clusters');
            $every = (int) config('engine.stories.scope.model_minutes', 30);
            if (Setting::systemOn() && Cache::add('stories_scopes_model', true, $every * 60)) {
                ScopeStories::dispatch();
                $this->line('  model part queued (llm-bulk)');
            }
        }

        return self::SUCCESS;
    }

    private function show(Scopes $scopes, int $id): int
    {
        $s = Story::find($id);
        if (! $s) {
            $this->error("no story {$id}");

            return self::FAILURE;
        }
        $saved = StoryScope::where('story_id', $id)->first();
        $scope = $saved ?? $scopes->refresh($s, false);
        $this->info("Story {$s->id}: {$s->title}".($saved ? '' : '  (no scope saved yet: this is what code would build)'));
        foreach (['event' => $scope->event, 'who' => implode('; ', $scope->who ?? []), 'where' => implode('; ', $scope->where ?? []),
            'dates' => ($scope->from_date?->toDateString() ?? 'open').' to '.($scope->until_date?->toDateString() ?? 'open'),
            'includes' => implode('; ', $scope->includes ?? []), 'excludes' => implode('; ', $scope->excludes ?? []),
            'terms' => implode(', ', $scope->terms ?? []), 'by' => $scope->by.($scope->locked ? ' · locked: '.implode(', ', $scope->locked) : '')] as $k => $v) {
            $this->line(sprintf('  %-9s %s', $k, $v));
        }
        $pinned = StoryItem::where('story_id', $id)->where('item_type', 'headline')->where('pinned', true)->pluck('item_id')->flip();
        $this->info('Headlines against it (inside: specific ≥ '.config('engine.stories.scope.attach').', rare names and places, one in the title; outside: score < '.config('engine.stories.scope.release').')');
        foreach ($s->headlines()->orderByDesc('published_at')->get() as $h) {
            $fit = $scopes->fits($scope, $scopes->text($h), $h->published_at, null, $h->englishTitle());
            $this->line(sprintf('  %5.1f %4.2f %-7s %s%s  [%s]', $fit['score'], $fit['specific'], $fit['verdict'], isset($pinned[$h->id]) ? '(pinned) ' : '', mb_substr($h->englishTitle(), 0, 90), implode('; ', $fit['reasons'])));
        }
        $graph = app(StoryGraph::class);
        if ($c = $graph->clusterOf($id)) {
            $this->info("Cluster: {$c['label']} ({$c['size']} stories)");
            foreach ($c['stories'] as $o) {
                $this->line("  {$o['id']} {$o['title']}");
            }
        }
        foreach ($graph->linksFor($s) as $l) {
            $this->line("  {$l['relation']} {$l['id']} {$l['title']}".($l['note'] ? " — {$l['note']}" : ''));
        }

        return self::SUCCESS;
    }

    /**
     * Old decision vs new, on real suggestions recorded in advise mode. Each headline is tested (title only: the samples
     * keep no summary) against its story's scope (fits) and against all the scopes in the file (best(), as the grouping
     * would), with the entity counts of the file (entities_top, else counted over its scopes).
     */
    private function replay(Scopes $scopes, string $file): int
    {
        $data = json_decode((string) @file_get_contents($file), true);
        if (! is_array($data) || ! isset($data['scopes'], $data['attach_samples'])) {
            $this->error("{$file}: not a replay file (scopes, attach_samples)");

            return self::FAILURE;
        }
        $dec = fn ($v) => is_string($v) ? (json_decode($v, true) ?? []) : ($v ?? []);
        $all = collect($data['scopes'])->mapWithKeys(fn ($r) => [(int) $r['story_id'] => new StoryScope(['story_id' => (int) $r['story_id'], 'event' => $r['event'] ?? '',
            'who' => $dec($r['who']), 'where' => $dec($r['where']), 'terms' => $dec($r['terms'] ?? []), 'includes' => $dec($r['includes'] ?? []),
            'excludes' => $dec($r['excludes'] ?? []), 'from_date' => $r['from_date'] ?? null, 'until_date' => $r['until_date'] ?? null])]);
        $df = [];
        foreach ($all as $scope) {
            foreach ($scopes->entityRows($scope) as $row) {
                $df[$row['norm']] = ($df[$row['norm']] ?? 0) + 1;
            }
        }
        foreach ($data['entities_top'] ?? [] as $e) {
            $df[$e['norm']] = max($df[$e['norm']] ?? 0, (int) $e['n']);
        }
        $scopes->useFrequency($df);
        $live = $scopes->indexed($all);
        $now = $data['now'] ?? now()->toDateTimeString();
        $n = ['samples' => 0, 'inside' => 0, 'attached_same' => 0, 'attached_other' => 0, 'ambiguous_or_none' => 0, 'no_scope' => 0];
        $kept = $dropped = [];
        foreach ($data['attach_samples'] as $i => $row) {
            $d = $row['detail'] ?? $row;
            $n['samples']++;
            $scope = $all[(int) $d['story_id']] ?? null;
            if (! $scope) {
                $n['no_scope']++;

                continue;
            }
            $fit = $scopes->fits($scope, $d['headline'], $now, null, $d['headline']);
            $best = $scopes->best($live, $d['headline'], $now, null, [], $d['headline']);
            $where = $best ? ($best[0] === (int) $d['story_id'] ? 'same' : 'other') : 'none';
            $n['inside'] += $fit['verdict'] === 'inside' ? 1 : 0;
            $n[['same' => 'attached_same', 'other' => 'attached_other', 'none' => 'ambiguous_or_none'][$where]]++;
            $line = sprintf('#%-3d %-7s %-5s s%4.2f (was %3.1f) story %d "%s" ← %s  [%s]', $i, $fit['verdict'], $where === 'other' ? "→{$best[0]}" : $where,
                $fit['specific'], $d['score'], $d['story_id'], mb_substr($d['story'] ?? '', 0, 45), mb_substr($d['headline'], 0, 90), implode('; ', $fit['reasons']));
            $fit['verdict'] === 'inside' ? $kept[] = $line : $dropped[] = $line;
        }
        $this->info('Kept inside ('.count($kept).')');
        foreach ($this->option('all') ? $kept : array_slice($kept, 0, 40) as $l) {
            $this->line('  '.$l);
        }
        $this->info('No longer inside ('.count($dropped).')');
        foreach ($this->option('all') ? $dropped : array_slice($dropped, 0, 40) as $l) {
            $this->line('  '.$l);
        }
        foreach ($data['release'] ?? [] as $d) {
            if ($scope = $all[(int) $d['story_id']] ?? null) {
                $fit = $scopes->fits($scope, $d['headline'], $now, null, $d['headline']);
                $this->line(sprintf('  release? %-7s (was outside) story %d ← %s', $fit['verdict'], $d['story_id'], mb_substr($d['headline'], 0, 80)));
            }
        }
        $this->info(sprintf('%d samples: %d still inside their story (fits); as the grouping decides (best of all %d scopes): %d same story, %d another, %d none or ambiguous; %d without a scope in the file',
            $n['samples'], $n['inside'], $all->count(), $n['attached_same'], $n['attached_other'], $n['ambiguous_or_none'], $n['no_scope']));

        return self::SUCCESS;
    }
}
