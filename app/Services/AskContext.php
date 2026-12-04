<?php

namespace App\Services;

use App\Jobs\DailyNotes;
use App\Models\DailyDigest;
use App\Models\Headline;
use App\Models\Summary;
use App\Support\Topics;
use App\Views\Pages;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * What the analyst reads to answer a question on the Ask page. The local model holds ~8k tokens,
 * so this is (1) a standing briefing — the latest check, brief, daily summary, data facts,
 * attention, weather — plus (2) a search of the last 7 days of headlines and the claim register
 * for the words in the question. Every section is labelled with what kind of information it is.
 */
class AskContext
{
    private const BUDGET = 15000;   // characters (~3.7k tokens), leaving room for history and the answer

    private const STOP = ['what', 'when', 'where', 'which', 'who', 'whom', 'whose', 'why', 'how', 'is', 'are', 'was', 'were', 'the',
        'and', 'for', 'with', 'about', 'from', 'that', 'this', 'there', 'their', 'have', 'has', 'had', 'does', 'did', 'any', 'anything',
        'tell', 'know', 'news', 'today', 'yesterday', 'week', 'latest', 'happening', 'going', 'should', 'would', 'could', 'been', 'into',
        'more', 'most', 'some', 'than', 'then', 'they', 'them', 'will', 'your', 'you', 'please', 'give', 'summary', 'summarize', 'qwen', 'right', 'now'];

    public function __construct(private Analyst $analyst, private DashboardData $data) {}

    public function build(string $question): string
    {
        $tz = app(Pages::class)->home()['timezone'] ?? 'UTC';
        $home = app(Pages::class)->home();
        $words = $this->keywords($question);
        $parts = [];
        $parts[] = '## NOW'."\n".now('UTC')->format('l j F Y, H:i').' UTC; '.now($tz)->format('H:i').' at home ('.\App\Support\Home::join($home['name'] ?? '?', \App\Support\Home::region(), \App\Support\Home::country()).').';

        $parts[] = "## RELEVANT HEADLINES (last 7 days, matching the question; [category] source, date)\n".$this->search($words);
        $claims = $this->claims($words);
        if ($claims) {
            $parts[] = "## TRACKED CLAIMS (unverified assertions in circulation; first/last seen)\n".$claims;
        }
        if ($s = Summary::latestOf('situation')) {
            $parts[] = '## LATEST 10-MINUTE CHECK ('.$s->created_at->format('H:i')." UTC)\n".Str::limit($s->content, 1400);
        }
        if ($s = Summary::latestOf('world_brief')) {
            $parts[] = '## HOURLY WORLD BRIEF ('.$s->created_at->format('H:i')." UTC)\n".Str::limit($s->content, 1400);
        }
        if ($d = DailyDigest::where('kind', 'public')->orderByDesc('date')->first()) {
            $parts[] = '## DAILY SUMMARY ('.$d->date->toDateString().")\n".Str::limit($d->content, 1600);
        }
        if ($n = $this->analyst->memories('daily_notes', ['limit' => 1])[0] ?? null) {
            $parts[] = "## YOUR PRIVATE NOTES ({$n['key']}): main storylines and watch list\n"
                .DailyNotes::section($n['content'], 'Main storylines', 1200)."\n".DailyNotes::section($n['content'], 'Watch list', 500);
        }
        $parts[] = "## DATA (measured facts, last 24 hours)\n".DailyNotes::facts();
        $parts[] = "## ATTENTION (what people bet on and look up: beliefs, NOT facts)\n".DailyNotes::attention();
        $parts[] = "## WEATHER NOW\n".collect($this->data->locations())->map(fn ($p) => sprintf('%s: %s°C, wind %s km/h',
            $p['name'], isset($p['weather']['current']) ? round($p['weather']['current']['temp']) : '?',
            isset($p['weather']['current']) ? round($p['weather']['current']['wind']) : '?'))->implode('; ');
        $parts[] = '## READER\'S TOPICS OF INTEREST: '.Topics::promptLine();

        // keep within budget: drop from the end (least specific) if needed
        $out = '';
        foreach ($parts as $p) {
            if (mb_strlen($out) + mb_strlen($p) > self::BUDGET) {
                $out .= "\n\n".mb_strimwidth($p, 0, max(0, self::BUDGET - mb_strlen($out) - 4), '…');
                break;
            }
            $out .= ($out ? "\n\n" : '').$p;
        }

        return $out;
    }

    /** Headlines of the last 7 days that match a question's words (for Archon on Discord: a few lines, not the briefing). */
    public function matching(string $question, int $take = 8): string
    {
        $words = $this->keywords($question);

        return $words->isEmpty() ? '' : $this->search($words, $take);
    }

    /** Distinct meaningful words of the question (and reader topics it mentions). */
    public function keywords(string $q): Collection
    {
        return collect(preg_split('/[^\p{L}\p{N}\-]+/u', mb_strtolower($q)))
            ->filter(fn ($w) => mb_strlen($w) >= 3 && ! in_array($w, self::STOP))->unique()->take(10)->values();
    }

    private function search(Collection $words, int $take = 28): string
    {
        $cat = collect(\App\Support\Sources::all())->map(fn ($s) => $s['category']);
        $names = collect(\App\Support\Sources::all())->map(fn ($s) => $s['name']);
        $q = Headline::where('published_at', '>=', now()->subDays(7));
        if ($words->isNotEmpty()) {
            // accents: SQLite's LIKE ignores case but not accents ("periferico" ≠ "Periférico"), so letters that may carry
            // one are wildcards here, and the PHP check below (accents removed on both sides) keeps only real matches
            $q->where(fn ($w) => $words->each(function ($word) use ($w) {
                $pattern = '%'.preg_replace('/[aeiouncáéíóúñü]/u', '_', self::plain($word)).'%';
                $w->orWhere('title', 'like', $pattern)->orWhere('title_en', 'like', $pattern);
            }));
        }
        $plainWords = $words->map(fn ($w) => self::plain($w));
        $found = $q->orderByDesc('published_at')->limit(600)->get()
            ->map(fn ($h) => ['h' => $h, 'hits' => $plainWords->filter(fn ($w) => Str::contains(self::plain($h->englishTitle().' '.$h->title), $w))->values()]);
        // a rare word counts for more than a common one: "periferico" beats "shut" and "down"
        $df = $found->flatMap(fn ($x) => $x['hits'])->countBy();
        $rows = $found->map(fn ($x) => $x + ['score' => round($x['hits']->sum(fn ($w) => 1 / max(1, $df[$w] ?? 1)), 4)])
            ->filter(fn ($x) => $words->isEmpty() || $x['hits']->isNotEmpty())
            ->sortByDesc(fn ($x) => [$x['score'], $x['h']->published_at->timestamp])->take($take);
        if ($rows->isEmpty()) {
            return '(nothing in the last 7 days matches the question\'s words)';
        }

        return $rows->map(fn ($x) => sprintf('- [%s] %s, %s: %s', $cat[$x['h']->source_key] ?? '?', Str::limit($names[$x['h']->source_key] ?? $x['h']->source_key, 30, ''),
            $x['h']->published_at->format('M j H:i'), $x['h']->englishTitle()))->implode("\n");
    }

    /** Lower case, accents removed: "Bogotá" → "bogota". */
    public static function plain(string $s): string
    {
        $s = \Normalizer::normalize(mb_strtolower($s), \Normalizer::FORM_D);

        return preg_replace('/\p{Mn}+/u', '', $s);
    }

    private function claims(Collection $words): string
    {
        if ($words->isEmpty()) {
            return '';
        }

        return collect($this->analyst->claims(200))
            ->filter(fn ($c) => $words->contains(fn ($w) => Str::contains(self::plain($c['text']), self::plain($w))))->take(6)
            ->map(fn ($c) => sprintf('- "%s" (first seen %s, last %s; %d news / %d social mentions%s)', $c['text'], substr($c['first_seen'], 0, 10),
                substr($c['last_seen'], 0, 10), $c['news'], $c['social'], $c['resurfaced_count'] ? ', resurfaced '.$c['resurfaced_count'].'×' : ''))
            ->implode("\n");
    }
}
