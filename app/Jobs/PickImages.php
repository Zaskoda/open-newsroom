<?php

namespace App\Jobs;

use App\Models\Headline;
use App\Models\Story;
use App\Models\WikiEvent;
use App\Services\Stories;
use App\Support\Gazetteer;
use App\Support\Images;
use App\Support\Sources;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Picks one image per top story, by rules, without the model and without downloading anything:
 *
 *  candidates  the pictures that came with its reporting (feed media tags, the article page's own image),
 *              and the lead images of the Wikipedia articles its Wikipedia entries link to;
 *  junk out    tiny or banner-shaped, telltale names (logo, default…), and any picture one source uses
 *              on 3+ different items (a placeholder);
 *  ranking     two outlets using the same photo (a wire photo of the event) > a Wikipedia image whose
 *              description shares 2+ words with the story > an outlet's own photo for its article >
 *              a Wikipedia image sharing 1 word. Countries' articles are skipped (flags and maps).
 */
class PickImages implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 600;

    public int $uniqueFor = 21600;   // no second copy while one waits (the lock lifts when it runs); 6 h at most

    public function handle(): void
    {
        $names = collect(\App\Support\Sources::all())->map(fn ($s) => $s['name']);
        foreach (Stories::top(40, 0.3) as $story) {
            $mine = Stories::words($story->title.' '.implode(' ', array_slice($story->known ?? [], 0, 3)));
            $cands = [];

            // 1. pictures from its reporting (full-treatment sources only; aggregator thumbnails are copies)
            $heads = $story->headlines()->whereNotNull('image_url')->orderByDesc('published_at')->limit(30)->get()
                ->filter(fn ($h) => Sources::full($h->source_key) && ! Images::junk($h->image_url, $h->image_w, $h->image_h));
            $files = $heads->countBy(fn ($h) => strtolower(preg_replace('/[^a-z0-9]/i', '', pathinfo(parse_url($h->image_url, PHP_URL_PATH) ?? '', PATHINFO_FILENAME))));
            foreach ($heads as $h) {
                if ($this->placeholder($h)) {
                    continue;
                }
                $file = strtolower(preg_replace('/[^a-z0-9]/i', '', pathinfo(parse_url($h->image_url, PHP_URL_PATH) ?? '', PATHINFO_FILENAME)));
                $shared = count(array_intersect_key($mine, Stories::words(Images::words($h->image_url, $h->image_alt))));
                $agree = strlen($file) > 8 && ($files[$file] ?? 0) >= 2;
                $cands[] = ['score' => ($agree ? 6 : 3) + min(2, $shared) + ($h->image_w >= 600 ? 0.5 : 0), 'url' => $h->image_url, 'kind' => 'outlet',
                    'alt' => $h->image_alt, 'credit' => $names[$h->source_key] ?? $h->source_key, 'credit_url' => $h->url, 'licence' => null];
            }

            // 2. Wikipedia: the articles its Wikipedia entries link to (never a country's own article)
            $links = WikiEvent::whereIn('headline_id', $story->headlines()->pluck('id'))->get()
                ->flatMap(fn ($w) => $w->links ?? [])->unique()->reject(fn ($t) => Gazetteer::countries($t) && count(Stories::words($t)) <= 1)   // a country or state: flags, maps, seals
                ->take(5);
            foreach ($links as $title) {
                if (! ($w = Images::wikipedia($title))) {
                    continue;
                }
                $shared = count(array_intersect_key($mine, Stories::words($w['title'].' '.($w['alt'] ?? ''))));
                if ($shared >= 1) {
                    $cands[] = ['score' => $shared >= 2 ? 4 + min(2, $shared - 2) : 2] + $w;
                }
            }

            usort($cands, fn ($a, $b) => $b['score'] <=> $a['score']);
            // the best one that a browser will actually show (some sites forbid showing their pictures elsewhere)
            $pick = collect($cands)->unique('url')->first(fn ($c) => Images::usable($c['url']));
            $story->forceFill(['image' => $pick ? array_diff_key($pick, ['score' => 1]) : null])->saveQuietly();
        }
    }

    /** One source using this exact picture on 3+ different items in a week = its placeholder or logo. */
    private function placeholder(Headline $h): bool
    {
        static $seen = [];

        return $seen[$h->source_key.'|'.$h->image_url] ??= Headline::where('source_key', $h->source_key)
            ->where('image_url', $h->image_url)->where('published_at', '>=', now()->subDays(7))->count() >= 3;
    }
}
