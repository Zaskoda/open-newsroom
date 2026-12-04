<?php

namespace App\Services;

use App\Models\Headline;
use App\Support\Headlines;
use App\Support\Topics;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Topic streams with an importance score per item. The idea: a post from a SPECIALIZED source
 * that posts rarely (a release, a forum announcement) is likely to matter; an item from a GENERAL
 * source (Fark, a Google News search, Nostr trending) matters mainly when it is part of a trend —
 * the same story in other sources — or ties in with your topics of interest.
 *
 *   score = scope (specialized 3, search 1, general 0)
 *         + rarity for specialized sources (≤1 post a week +3, ≤3 +2, ≤10 +1)
 *         + trend (+2 per other source with a similar title within 48 h, at most +4)
 *         + your topics of interest (+2)
 *         − age (1 per day)
 */
class Interests
{
    public function streams(int $days = 7): array
    {
        return Cache::remember("interests:$days", 600, fn () => $this->build($days));
    }

    private function build(int $days): array
    {
        $map = collect(config('engine.source_topics'));
        $groups = config('engine.topic_groups');
        $names = collect(\App\Support\Sources::all())->map(fn ($s) => $s['name']);
        $keys = $map->filter(fn ($v) => ! array_intersect($v[0], array_keys($groups['world']['topics'])) || $v[1] === 'specialized')->keys();
        $perWeek = Headline::whereIn('source_key', $keys)->where('published_at', '>=', now()->subDays(14))
            ->selectRaw('source_key, count(*) / 2.0 as n')->groupBy('source_key')->pluck('n', 'source_key');
        $items = Headline::whereIn('source_key', $keys)->where('published_at', '>=', now()->subDays($days))
            ->orderByDesc('published_at')->limit(3000)->get(['id', 'source_key', 'title', 'title_en', 'url', 'published_at']);

        // trend: other sources with a similar title within 48 h (compared inside each topic only)
        $byTopic = [];
        foreach ($items as $h) {
            foreach ($map[$h->source_key][0] as $t) {
                $byTopic[$t][] = $h;
            }
        }
        $trend = [];
        foreach ($byTopic as $list) {
            $list = array_slice($list, 0, 400);
            foreach ($list as $i => $a) {
                foreach ($list as $j => $b) {
                    if ($j <= $i || $a->source_key === $b->source_key || abs($a->published_at->diffInHours($b->published_at)) > 48) {
                        continue;
                    }
                    if ($this->sameStory($a->englishTitle(), $b->englishTitle())) {
                        $trend[$a->id][$b->source_key] = true;
                        $trend[$b->id][$a->source_key] = true;
                    }
                }
            }
        }

        $scored = $items->map(function ($h) use ($map, $perWeek, $trend, $names) {
            [$topics, $scope] = $map[$h->source_key];
            $rate = (float) ($perWeek[$h->source_key] ?? 0);
            $others = count($trend[$h->id] ?? []);
            $mine = Topics::matches($h->englishTitle());
            $score = ['specialized' => 3, 'search' => 1, 'general' => 0][$scope]
                + ($scope === 'specialized' ? ($rate <= 1 ? 3 : ($rate <= 3 ? 2 : ($rate <= 10 ? 1 : 0))) : 0)
                + min(4, 2 * $others) + ($mine ? 2 : 0)
                - $h->published_at->diffInHours(now()) / 24;
            $why = array_filter([$scope === 'specialized' ? 'specialized source'.($rate <= 3 ? ', posts rarely' : '') : null,
                $others ? "also in {$others} other source".($others > 1 ? 's' : '') : null, $mine ? '★ '.implode(', ', $mine) : null]);

            return ['id' => $h->id, 'title' => $h->englishTitle(), 'url' => $h->url, 'source' => $names[$h->source_key] ?? $h->source_key,
                'source_key' => $h->source_key, 'scope' => $scope, 'topics' => $topics, 'score' => round($score, 1), 'why' => array_values($why),
                'at' => $h->published_at?->toIso8601String()];
        });

        // the same story from two sources counts once (the higher score stays)
        $dedupe = function (Collection $c) {
            $kept = collect();
            foreach ($c->sortByDesc('score') as $x) {
                if (! $kept->contains(fn ($k) => $this->sameStory($k['title'], $x['title']))) {
                    $kept->push($x);
                }
            }

            return $kept;
        };
        $pick = fn (Collection $c, int $n) => $c->sortByDesc('score')->groupBy('source_key')->flatMap(fn ($g) => $g->take(3))
            ->sortByDesc('score')->take($n)->values()->all();

        return [
            // world news, Mexico and cyber have their own pages and checks: highlights are about your other subjects
            'highlights' => $pick($dedupe($scored->filter(fn ($x) => $x['score'] >= 3 && ! array_intersect($x['topics'], ['world', 'mexico', 'official', 'cyber']))), 12),
            'groups' => collect($groups)->except('world')->map(fn ($g, $gk) => ['key' => $gk, 'label' => $g['label'],
                'topics' => collect($g['topics'])->map(fn ($label, $tk) => ['key' => $tk, 'label' => $label,
                    'sources' => $map->filter(fn ($v) => in_array($tk, $v[0]))->keys()->map(fn ($k) => $names[$k] ?? $k)->values()->all(),
                    'items' => $pick($dedupe($scored->filter(fn ($x) => in_array($tk, $x['topics']))), 10)])->values()->all()])->values()->all(),
        ];
    }

    /**
     * Two titles tell the same story: at least 3 shared distinctive words (5+ letters, not the
     * subject's own name or filler), covering at least 40% of the shorter title's words.
     */
    private function sameStory(string $a, string $b): bool
    {
        static $stop = ['polkadot', 'bitcoin', 'nostr', 'fediverse', 'activitypub', 'release', 'releases', 'update', 'news', 'about', 'their',
            'there', 'would', 'could', 'after', 'first', 'local', 'snowboarding', 'snowboard', 'atari', 'anthropic', 'claude', 'ollama'];
        $words = fn ($s) => collect(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($s)))->filter(fn ($w) => mb_strlen($w) >= 5 && ! in_array($w, $stop))->unique();
        $wa = $words($a);
        $wb = $words($b);
        $shared = $wa->intersect($wb)->count();

        return $shared >= 3 && $shared / max(1, min($wa->count(), $wb->count())) >= 0.4;
    }
}
