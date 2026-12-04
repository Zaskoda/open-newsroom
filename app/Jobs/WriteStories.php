<?php

namespace App\Jobs;

use App\Models\FactCard;
use App\Models\Story;
use App\Support\Activity;
use App\Services\Analyst;
use App\Services\Stories;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Str;

/**
 * The analyst names the top stories and writes "what we know": a plain title and a few
 * attributed facts, from the story's headlines and fact cards. Only stories that are new or
 * have new coverage since they were last written; one story per call.
 */
class WriteStories implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 900;

    public int $uniqueFor = 21600;   // no second copy while one waits (the lock lifts when it runs); 6 h at most

    private const PER_RUN = 6;

    public const KINDS = ['conflict', 'politics', 'disaster', 'economy', 'climate', 'health', 'science', 'tech', 'cyber', 'crime',
        'society', 'culture', 'sports', 'local', 'other'];

    /** @param  int[]|null  $only  write just these stories now (a development spotted by the 10-minute check) */
    public function __construct(public ?array $only = null)
    {
        $this->onQueue('llm-bulk');   // long work: runs when no quick model job (checks, translation, narration) is waiting
    }

    /** Waits at most 40 min in line; skipped while the analyst is unreachable. See Middleware\Fresh. */
    public function middleware(): array
    {
        return [new \App\Jobs\Middleware\Fresh(40, false)];
    }

    public function uniqueId(): string
    {
        return $this->only ? 'stories-'.implode('-', $this->only) : 'stories';
    }

    public function handle(Analyst $llm, ?\App\Services\StoryCheck $check = null): void
    {
        $check ??= new \App\Services\StoryCheck;
        if (! $this->only) {
            // first, one event told as two stories: ask about the likeliest pairs and merge them (Services\StoryLinks)
            app(\App\Services\StoryLinks::class)->check($llm);
        }
        $names = collect(\App\Support\Sources::all())->map(fn ($x) => $x['name']);
        $due = $this->only ? Story::whereIn('id', $this->only)->get() : Stories::top(20, 1)->filter(fn (Story $s) => ! $s->written_at
            || $s->last_seen_at > $s->written_at && $s->updated_at > $s->written_at
            || FactCard::where('story_id', $s->id)->where('updated_at', '>', $s->written_at)->exists())->take(self::PER_RUN);
        // a story a measurement started (Services\DataFacts) has its text written by code; the model has nothing to add
        // until there is coverage, so it is never asked to write one without headlines
        $due = $due->filter(fn (Story $s) => $s->model !== 'data' || $s->headlines()->exists());
        if ($due->isEmpty()) {
            return;
        }
        Activity::start('llm', 'Writing stories', "{$due->count()} stories to name and summarise");
        $done = 0;
        try {
            foreach ($due->values() as $i => $s) {
                Activity::step('llm', mb_substr($s->title, 0, 80), $i / $due->count());
                $heads = $s->headlines()->orderByDesc('published_at')->limit(20)->get()
                    ->map(fn ($h) => '- '.$h->englishTitle().' ('.($names[$h->source_key] ?? $h->source_key).', '.$h->published_at?->format('M j H:i').')');
                $cards = $s->cards()->latest()->limit(6)->get()->map(fn ($c) => '- '.$c->line());
                // measurements first (exact, from the measuring body: Services\DataFacts), then the newest from articles
                $factRows = $s->facts()->orderByRaw("tier = 'data' desc")->latest()->limit(14)->get();
                $facts = $factRows->map(fn ($f) => '- '.$f->line());
                // the outlets' own summaries from their feeds: more than a headline, less than the article (never an aggregator's)
                $teasers = $s->headlines()->whereIn('source_key', \App\Support\Sources::keys(\App\Support\Sources::FULL))->whereNotNull('summary')
                    ->orderByDesc('published_at')->limit(30)->get()->filter(fn ($h) => mb_strlen($h->summary) >= 80)->unique(fn ($h) => mb_substr($h->summary, 0, 60))->take(6)
                    ->map(fn ($h) => '- '.\Illuminate\Support\Str::limit($h->summary, 320, '…').' ('.($names[$h->source_key] ?? $h->source_key).')');
                $system = 'You edit one STORY for a news dashboard: several outlets\' coverage of the same event or development. Write: '
                    .'title (max 12 words, plain and specific, present tense, no clickbait, no quotes), known (3-5 bullets of WHAT WE KNOW, '
                    .'one sentence each, newest developments first, attributing anything contested: "Ukraine says…", "according to …"), '
                    .'kind (what the story IS, not how heavy it feels: conflict = war, attacks, the military; politics = governments, elections, '
                    .'diplomacy, state visits; disaster = natural disasters and accidents only; economy = business, banks, markets, trade, export rules; '
                    .'climate = climate and weather; health; science = research and space; tech = technology companies and products; cyber = hacks and outages; '
                    .'crime = crimes, trials, court rulings; society = migration, protests, rights, schools; culture = arts, music, film, the death of an artist; '
                    .'sports; local; other), mood (how a good TV reporter would sound telling it: level = routine; warm = human interest, good news; '
                    .'amused = odd or light, never with victims; excited = a win, launch, record, breakthrough; curious = science, discoveries, explainers; '
                    .'surprised = a twist or upset; concerned = warnings, health scares, a worsening situation; skeptical = disputed claims, spin; '
                    .'stern = crime, rulings, accountability; grave = deaths, disasters, war, suffering; urgent = breaking, developing, live; '
                    .'when torn between two, take the heavier), happened (the date the main event took place, YYYY-MM-DD, from the fact cards or the headline dates; empty if unclear), places (countries or cities, most specific first) and same (false if the headlines are clearly '
                    .'about unrelated events). Evidence has an order: FACTS and FACT CARDS first, then the outlets\' own summaries; a headline alone is only a sign that something is being covered, so state what only a headline says just when two different outlets\' headlines agree, and never its adjectives. Use only what is given; never name Upstract (an aggregator) as a source, name the original outlet or just state the fact; keep names and numbers exactly as written.';
                $strong = $facts->concat($cards)->concat($teasers)->implode("\n");   // the evidence without the headlines (StoryCheck)
                $user = ($facts->isNotEmpty() ? "FACTS (the strongest evidence, build on these; those marked [measured …] are readings from the measuring body itself, exact: use their numbers as given; the rest are from articles we read):\n".$facts->implode("\n")."\n\n" : '')
                    .($cards->isNotEmpty() ? "FACT CARDS (each from one article):\n".$cards->implode("\n")."\n\n" : '')
                    .($teasers->isNotEmpty() ? "OUTLETS' OWN SUMMARIES (from their feeds):\n".$teasers->implode("\n")."\n\n" : '')
                    ."HEADLINES (newest first; signs of what is being covered, often vague or exaggerated):\n".$heads->implode("\n");
                $schema = ['type' => 'object', 'required' => ['title', 'known', 'kind', 'mood', 'places', 'same'], 'properties' => [
                        'title' => ['type' => 'string'], 'happened' => ['type' => 'string'], 'known' => ['type' => 'array', 'items' => ['type' => 'string'], 'minItems' => 1, 'maxItems' => 5],
                        'kind' => ['type' => 'string', 'enum' => self::KINDS],
                        'mood' => ['type' => 'string', 'enum' => \App\Support\Moods::ALL],
                        'places' => ['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => 5], 'same' => ['type' => 'boolean'],
                    ]];
                $r = $llm->ask('stories.write', $system, $user, 500, $schema, 0.2);
                $c = json_decode($r['content'], true);
                // code checks against what it was shown; one retry with the problems spelled out (Services\StoryCheck)
                if (config('engine.stories.check') && is_array($c) && ! empty($c['title'])) {
                    // with facts, also against the facts: every fact of value once, none twice, no number only a headline has
                    $against = $factRows->isNotEmpty() ? [$factRows->pluck('text')->all(), $strong] : [null, null];
                    $first = $check->problems($c, $user, ...$against);
                    if ($first['hard'] || $first['soft']) {
                        $c = $this->retry($llm, $check, $s, $c, $first, $system, $user, $schema, $r, $against);
                        if ($c === null) {
                            continue;   // the earlier text stays
                        }
                    }
                }
                if (! is_array($c) || empty($c['title'])) {
                    continue;
                }
                $s->update(['title' => Str::limit(trim($c['title'], " \"'"), 180, '…'), 'known' => array_values($c['known']), 'kind' => $c['kind'],
                    'mood' => in_array($c['mood'] ?? null, \App\Support\Moods::ALL, true) ? $c['mood'] : null,
                    'places' => $c['places'], 'written_at' => now(), 'model' => $r['model'],
                    'happened_on' => $s->happened_on ?? \App\Support\EventDate::clean($c['happened'] ?? null, $s->last_seen_at),
                    'importance' => \App\Support\Kinds::leftOut($c['kind']) ? 0 : $s->importance]);
                if (($c['same'] ?? true) === false) {
                    // the analyst says these headlines are more than one event: keep the one it wrote about
                    logger()->info("story {$s->id} split: released ".Stories::split($s->fresh()).' headlines');
                }
                $done++;
            }
        } finally {
            Activity::finish('llm', "{$done} stories written");
        }
    }

    /**
     * The first answer failed a check: ask once more with the problems spelled out. Returns the answer to save, or
     * null when the retry still has a hard problem and the story already has a text worth keeping.
     */
    private function retry(Analyst $llm, \App\Services\StoryCheck $check, Story $s, array $c, array $first, string $system, string $user, array $schema, array &$r, array $against = [null, null]): ?array
    {
        $second = null;
        try {
            $r2 = $llm->ask('stories.write', $system, $user."\n\nYOUR PREVIOUS ANSWER:\n".json_encode(\Illuminate\Support\Arr::only($c, ['title', 'known', 'kind']), JSON_UNESCAPED_UNICODE)
                ."\n\n".$check->correction($first), 500, $schema, 0.2);
            $c2 = json_decode($r2['content'], true);
            if (is_array($c2) && ! empty($c2['title'])) {
                $second = $check->problems($c2, $user, ...$against);
                if (count($second['hard']) <= count($first['hard'])) {
                    [$c, $r] = [$c2, $r2];   // the retry is no worse: use it
                } else {
                    $second = $first;
                }
            }
        } catch (\Throwable $e) {
            logger()->warning("story {$s->id} retry: ".$e->getMessage());
        }
        $left = $second ?? $first;
        $keepOld = $left['hard'] && ! empty($s->known);   // it has a text already: an unreliable new one does not replace it
        \App\Models\StoryCheck::create(['story_id' => $s->id, 'outcome' => ! $left['hard'] ? 'fixed' : ($keepOld ? 'kept_old' : 'flagged'),
            'first' => $first, 'second' => $second, 'rejected' => $keepOld ? \Illuminate\Support\Arr::only($c, ['title', 'known', 'kind', 'mood']) : null, 'model' => $r['model'] ?? null]);
        if ($keepOld) {
            $s->update(['written_at' => now()]);   // not asked again until there is new coverage

            return null;
        }

        return $c;
    }
}
