<?php

namespace App\Jobs;

use App\Models\FactCard;
use App\Models\Headline;
use App\Models\StoryItem;
use App\Support\Activity;
use App\Services\Analyst;
use App\Services\Stories;
use App\Support\ArticleText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Fact cards: the analyst reads ONE article at a time and writes down what it reports: a short
 * summary, when, where, who, the numbers and who claims what. One article per call keeps facts
 * from different stories from blending (the old brief once put a Middle East attack in the home town).
 *
 * Each run reads a first article for every top-30 story that has none (breadth first), then a second for the
 * top 15, up to a few articles or a few minutes. Each reading also yields FACTS (`story_facts`): separate, specific
 * statements, kept one by one and checked against the text read.
 */
class FactCards implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 900;

    public int $uniqueFor = 21600;   // no second copy while one waits (the lock lifts when it runs); 6 h at most

    private const PER_RUN = 5;

    private const SECONDS = 300;

    public function __construct()
    {
        $this->onQueue('llm-bulk');   // long work: runs when no quick model job (checks, translation, narration) is waiting
    }

    /** Waits at most 40 min in line; skipped while the analyst is unreachable. See Middleware\Fresh. */
    public function middleware(): array
    {
        return [new \App\Jobs\Middleware\Fresh(40, false)];
    }

    public function handle(Analyst $llm): void
    {
        $check = new \App\Services\StoryCheck;
        $sources = \App\Support\Sources::all();
        // outlets whose pages we mostly fail to read (paywalls, blocks): tried last
        $poor = FactCard::where('source_type', 'article')->where('created_at', '>=', now()->subDays(3))->get(['source_name', 'confidence'])->groupBy('source_name')
            ->filter(fn ($g) => $g->count() >= 3 && $g->where('confidence', 'headline only')->count() / $g->count() >= 0.6)->keys()->all();
        $tried = FactCard::where('source_type', 'article')->pluck('source_id')->all();
        $first = collect();    // a first article for a story that has none read: breadth before depth
        $second = collect();   // a second one for the top stories
        foreach (Stories::top(30, 1)->reject(fn ($s) => \App\Support\Kinds::leftOut($s->kind))->values() as $rank => $s) {
            $have = FactCard::where('story_id', $s->id)->where('source_type', 'article')->where('confidence', '!=', 'headline only')->count();
            if ($have >= 2 || ($have >= 1 && $rank >= 15)) {
                continue;
            }
            $h = Headline::whereIn('id', StoryItem::where('story_id', $s->id)->where('item_type', 'headline')->pluck('item_id'))
                ->whereNotIn('id', $tried)->whereNotNull('url')->where('source_key', '!=', 'wiki_current')
                ->whereIn('source_key', \App\Support\Sources::keys(\App\Support\Sources::FULL))   // read only real reporting, never copies
                ->orderByDesc('published_at')->limit(6)->get()
                ->sortBy(fn ($h) => in_array($sources[$h->source_key]['name'] ?? $h->source_key, $poor, true) ? 1 : 0)->first();
            if ($h) {
                ($have ? $second : $first)->push([$s, $h]);
            }
        }
        $todo = $first->concat($second);
        if ($todo->isEmpty()) {
            return;
        }
        Activity::start('llm', 'Fact cards', sprintf('%d articles to read', min(self::PER_RUN, $todo->count())));
        $done = 0;
        $t0 = microtime(true);
        try {
            foreach ($todo->take(self::PER_RUN) as $i => [$story, $h]) {
                if (microtime(true) - $t0 > self::SECONDS) {
                    break;
                }
                Activity::step('llm', 'reading: '.mb_substr($h->englishTitle(), 0, 80), $i / self::PER_RUN);
                // the whole text is kept a while (Models\Article: checked against, read from the story page, searched); the model reads the start
                $whole = ArticleText::get($h->url, 30000) ?? \App\Models\Article::where('headline_id', $h->id)->value('text');
                \App\Models\Article::keep($h, $whole, 'page');
                $text = $whole ? mb_substr($whole, 0, 6000) : null;
                if (! $h->image_url && ($img = ArticleText::$lastImage)) {   // the page's own picture, linked
                    $h->update(['image_url' => mb_substr($img[0], 0, 1000), 'image_w' => $img[1], 'image_h' => $img[2],
                        'image_alt' => $img[3] ? mb_substr($img[3], 0, 500) : null]);
                }
                $name = $sources[$h->source_key]['name'] ?? $h->source_key;
                $r = $llm->ask('facts.card',
                    'You read ONE news article and write a fact card: only what THIS article reports. Return: summary (2-3 plain, '
                    .'neutral sentences: what happened, where, to whom, the scale), when (when it happened, as the article says it, e.g. "Monday evening"), happened (that date as YYYY-MM-DD, worked out from the '
                    .'publish date given: "Monday" in an article published on a Tuesday is the day before; leave it empty if the article does not '
                    .'say or it is only background), where '
                    .'(places, most specific first), who (people and organisations involved), numbers (each key figure with what it '
                    .'counts, e.g. "21 injured"), says (claims attributed to someone: "Police say…", "Iran\'s foreign ministry denies…"), '
                    .'facts (3 to 8 separate FACTS this article establishes: each one specific thing, complete by itself, with its name, number, place or date; '
                    .'no background, no opinion, no "the article says"; text = the fact in one short sentence; by = who says it when it rests on someone\'s word '
                    .'("police", "Iran\'s foreign ministry"), empty when the outlet states it as fact), '
                    .'confidence: "reported" if the outlet states it as fact, "claimed" if it rests on one party\'s word, "unclear" '
                    .'otherwise. Keep names and numbers exactly as written. Never add knowledge from outside the article. '
                    .($text ? '' : 'Only the headline and teaser are available: keep the card short and say nothing beyond them.'),
                    "Outlet: {$name}\nPublished: ".$h->published_at?->toDateTimeString()." UTC\nHeadline: ".$h->englishTitle()
                    ."\n".($text ? "\nARTICLE:\n{$text}" : "Teaser: ".($h->summary ?? '(none)')),
                    900,
                    ['type' => 'object', 'required' => ['summary', 'where', 'who', 'numbers', 'says', 'facts', 'confidence'], 'properties' => [
                        'facts' => ['type' => 'array', 'maxItems' => 8, 'items' => ['type' => 'object', 'required' => ['text'], 'properties' => ['text' => ['type' => 'string'], 'by' => ['type' => 'string']]]],
                        'summary' => ['type' => 'string'], 'when' => ['type' => 'string'], 'happened' => ['type' => 'string'],
                        'where' => ['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => 5],
                        'who' => ['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => 6],
                        'numbers' => ['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => 6],
                        'says' => ['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => 4],
                        'confidence' => ['type' => 'string', 'enum' => ['reported', 'claimed', 'unclear']],
                    ]], 0.1);
                $c = json_decode($r['content'], true);
                if (! is_array($c) || empty($c['summary'])) {
                    continue;
                }
                $card = FactCard::updateOrCreate(['source_type' => 'article', 'source_id' => $h->id], [
                    'story_id' => $story->id, 'summary' => $c['summary'], 'when' => $c['when'] ?? null,
                    'happened_on' => \App\Support\EventDate::clean($c['happened'] ?? null, $h->published_at),
                    'where' => $c['where'] ?? [], 'who' => $c['who'] ?? [], 'numbers' => $c['numbers'] ?? [], 'says' => $c['says'] ?? [],
                    'confidence' => $text ? ($c['confidence'] ?? null) : 'headline only', 'url' => $h->url, 'source_name' => $name,
                    'model' => $r['model'],
                ]);
                // FACTS: kept one by one, each checked against what was read (a number that is not there drops the fact)
                $read = $h->englishTitle()."\n".($text ?: (string) $h->summary);
                foreach (array_slice($c['facts'] ?? [], 0, $text ? 8 : 2) as $f) {
                    $fact = trim((string) ($f['text'] ?? ''));
                    if ($fact === '' || $check->unsupportedNumbers($fact, $read)) {
                        continue;
                    }
                    \App\Models\StoryFact::record($story->id, $fact, ['fact_card_id' => $card->id, 'claimed_by' => trim((string) ($f['by'] ?? '')) ?: null,
                        'tier' => $text ? 'article' : 'summary', 'source_name' => $name, 'url' => $h->url]);
                }
                $done++;
            }
        } finally {
            Activity::finish('llm', "{$done} fact cards written");
        }
    }
}
