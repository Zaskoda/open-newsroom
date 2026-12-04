<?php

namespace App\Jobs;

use App\Models\Headline;
use App\Models\Setting;
use App\Models\Snapshot;
use App\Services\Analyst;
use App\Services\DashboardData;
use App\Support\Activity;
use App\Support\Headlines;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Str;
use Throwable;

/**
 * Hourly: send what's new since the last run to the analyst's claim memory, tagged
 * NEWS (outlets, aggregator, official) or SOCIAL (Mastodon trending links; Bluesky later).
 * Claims that come back after 7+ days of silence are kept in a snapshot for the situation check.
 */
class TrackClaims implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 1500;

    public function __construct()
    {
        $this->onQueue('llm-bulk');   // long work: runs when no quick model job (checks, translation, narration) is waiting
    }

    /** Waits at most 60 min in line; skipped while the analyst is unreachable. See Middleware\Fresh. */
    public function middleware(): array
    {
        return [new \App\Jobs\Middleware\Fresh(60, false)];
    }

    public function handle(Analyst $analyst): void
    {
        $since = Setting::get('claims_since') ?? now()->subHours(2)->toIso8601String();
        $started = now();
        $names = collect(\App\Support\Sources::all())->map(fn ($s) => $s['name']);

        $news = Headline::where('created_at', '>', $since)
            ->whereIn('source_key', array_merge(DashboardData::sourcesIn('news'), DashboardData::sourcesIn('aggregator'), DashboardData::sourcesIn('official')))
            ->orderByDesc('published_at')->limit(150)->get();
        $titles = Headlines::dedupe($news->map(fn ($h) => $h->englishTitle()));
        $items = $news->filter(fn ($h) => $titles->contains($h->englishTitle()))->unique(fn ($h) => $h->englishTitle())->take(50)
            ->map(fn ($h) => ['kind' => 'news', 'source' => Str::limit($names[$h->source_key] ?? $h->source_key, 110, ''),
                'title' => Str::limit($h->englishTitle(), 480, ''), 'url' => $h->url, 'at' => $h->published_at?->toIso8601String()])->values();

        $seen = collect(Setting::get('claims_social_seen', []));
        $social = collect(Snapshot::get('mastodon', 'trends')?->data['links'] ?? [])
            ->reject(fn ($l) => $seen->contains($l['url']))->take(15)
            ->map(fn ($l) => ['kind' => 'social', 'source' => 'Mastodon trending', 'title' => Str::limit($l['title'], 480, ''),
                'url' => $l['url'], 'at' => now()->toIso8601String()])->values();
        $bsky = Snapshot::get('bluesky', 'trends')?->data ?? [];
        $bskyLinks = collect(array_merge($bsky['links_rising'] ?? [], $bsky['links'] ?? []))
            ->filter(fn ($l) => ($l['title'] ?? null) && $l['authors_1h'] >= 10)->unique('key')
            ->reject(fn ($l) => $seen->contains($l['key']))->take(20)
            ->map(fn ($l) => ['kind' => 'social', 'source' => 'Bluesky ('.$l['authors_1h'].' sharers/h, '.$l['domain'].')',
                'title' => Str::limit($l['title'], 480, ''), 'url' => $l['key'], 'at' => now()->toIso8601String()])->values();
        $nostr = Headline::where('source_key', 'nostr')->where('created_at', '>', $since)->latest('id')->limit(10)->get()
            ->reject(fn ($h) => $seen->contains($h->url))
            ->map(fn ($h) => ['kind' => 'social', 'source' => 'Nostr (trending)', 'title' => Str::limit($h->title, 480, ''),
                'url' => $h->url, 'at' => $h->published_at?->toIso8601String()])->values();
        $social = $social->concat($bskyLinks)->concat($nostr);
        $items = $items->concat($nostr);
        $items = $items->concat($bskyLinks);
        if ($items->isEmpty()) {
            Setting::put('claims_since', $started->toIso8601String());

            return;
        }

        Activity::start('llm', 'Claim tracking', "matching {$items->count()} items to known claims");
        $summary = 'failed';
        try {
            $r = $analyst->trackClaims($items->all());
            Setting::put('claims_since', $started->toIso8601String());
            Setting::put('claims_social_seen', $seen->concat($social->pluck('url'))->take(-300)->values()->all());
            // keep recent resurfacings (3 days) for the situation check
            $keep = collect(Snapshot::get('claims', 'resurfaced')?->data ?? [])
                ->filter(fn ($x) => ($x['detected_at'] ?? '') >= now()->subDays(3)->toIso8601String())
                ->concat(collect($r['resurfaced'])->map(fn ($x) => $x + ['detected_at' => now()->toIso8601String()]));
            Snapshot::put('claims', 'resurfaced', $keep->values()->all());
            $summary = count($r['new']).' new claims, '.count($r['resurfaced']).' resurfaced, '.$r['mentions'].' mentions';
        } catch (Throwable $e) {
            $summary = 'failed: '.Str::limit($e->getMessage(), 80);
            throw $e;
        } finally {
            Activity::finish('llm', $summary);
        }
    }
}
