<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Story extends Model
{
    protected $guarded = [];

    protected $casts = ['known' => 'array', 'places' => 'array', 'countries' => 'array', 'first_seen_at' => 'datetime', 'last_seen_at' => 'datetime', 'written_at' => 'datetime', 'happened_on' => 'date', 'developed_at' => 'datetime', 'confirmed_at' => 'datetime', 'image' => 'array', 'aired' => 'array', 'last_aired_at' => 'datetime', 'followed_since' => 'datetime', 'merge_record' => 'array'];

    public function items(): HasMany
    {
        return $this->hasMany(StoryItem::class);
    }

    public function cards(): HasMany
    {
        return $this->hasMany(FactCard::class);
    }

    public function facts(): HasMany
    {
        return $this->hasMany(StoryFact::class);
    }

    public function headlines()
    {
        return Headline::whereIn('id', $this->items()->where('item_type', 'headline')->pluck('item_id'));
    }

    public function wikiEvents()
    {
        return WikiEvent::whereIn('id', $this->items()->where('item_type', 'wiki_event')->pluck('item_id'));
    }

    public function scopeLive($q)
    {
        return $q->whereNull('merged_into')->where('last_seen_at', '>=', now()->subHours(72));
    }

    /** Words a short title may not end on ("Spain's vote on the" → "Spain's vote"). */
    private const DANGLING = ['the', 'a', 'an', 'of', 'in', 'on', 'at', 'to', 'for', 'with', 'by', 'from', 'as', 'and', 'or', 'but', 'its', 'his',
        'her', 'their', 'after', 'over', 'into', 'amid', 'that', 'which', 'who', 'is', 'are', 'was', 'were', 'be', 'has', 'have', 'than'];

    /**
     * A very short title for the story (about six words), said by the anchor when she hands over ("Here's Jag Wire with
     * Spain's election talks") and shown on the running-order card. Built by code, no model: the story scope's event
     * (`story_scopes.event`, Services\Scopes) cut at its first clause, else the title trimmed the same way.
     */
    public function short(int $words = 6): string
    {
        $event = StoryScope::where('story_id', $this->id)->value('event');
        $from = $event && trim($event) !== '' && trim($event) !== trim((string) $this->title) ? $event : (string) $this->title;
        $short = self::clip($from, $words);
        // a scope event cut too short to say anything ("Talks"), or nothing left: the title instead
        if (str_word_count($short) < 2 && $from !== (string) $this->title) {
            $short = self::clip((string) $this->title, $words);
        }

        return $short !== '' ? $short : (string) $this->title;
    }

    /** "Spain's far-right Vox wins most seats in snap election, polls show" → "Spain's far-right Vox wins most seats". */
    public static function clip(string $text, int $words = 6): string
    {
        $t = trim(preg_replace('/\s+/u', ' ', strip_tags($text)));
        $t = rtrim($t, " .!?;:");
        // the first clause: before a colon, a dash, a semicolon, or ", " / " as " / " after " (when enough is left)
        foreach (['/:\s/u', '/\s[—–-]\s/u', '/;\s/u', '/,\s/u', '/\s(?:after|as|amid|while|following|which|who|because|despite)\s/iu'] as $re) {
            $parts = preg_split($re, $t, 2);
            if (count($parts) === 2 && str_word_count($parts[0]) >= 3) {
                $t = $parts[0];
            }
        }
        // still too long: cut at a joining word too ("Spain's general election and the coalition talks" → "Spain's general election")
        if (str_word_count($t) > $words) {
            $parts = preg_split('/\s(?:and|that|with|in which|over|against)\s/iu', $t, 2);
            if (count($parts) === 2 && str_word_count($parts[0]) >= 3) {
                $t = $parts[0];
            }
        }
        $w = preg_split('/\s+/u', $t);
        // a whole clause a little over the limit reads better than one cut mid-phrase ("…Duterte Pleads Not")
        if (count($w) > $words + 4) {
            $all = $w;
            $w = array_slice($all, 0, $words);
            // never cut through a name ("…upheld Nicolas | Sarkozy's sentence"): take the following capitalised words too.
            // Not in a Title Cased Headline, where every word is capitalised.
            $caps = count(array_filter($all, fn ($x) => preg_match('/^\p{Lu}/u', $x)));
            if ($caps / count($all) < 0.7) {
                for ($i = $words; $i < min(count($all), $words + 3) && preg_match('/^\p{Lu}/u', end($w)) && preg_match('/^\p{Lu}/u', $all[$i]); $i++) {
                    $w[] = $all[$i];
                }
            }
            // a cut that ends on a possessive ("Sarkozy's") reads as unfinished: say the name alone
            $w[count($w) - 1] = preg_replace('/[\'’]s$/u', '', end($w));
        }
        while (count($w) > 2 && in_array(mb_strtolower(trim(end($w), ",'\"")), self::DANGLING, true)) {
            array_pop($w);
        }

        return trim(rtrim(implode(' ', $w), ',;:'));
    }

    /**
     * How widely the story is reported (item 10 of the 2026-11-30 broadcast notes): the distinct outlets doing their own
     * reporting (headlines from full-treatment sources, plus the outlets its facts and fact cards were read from), and
     * how many aggregator entries picked it up (Upstract and the like: counted as breadth, never named).
     *
     * @return array{outlets: string[], count: int, echo: int}
     */
    public function breadth(): array
    {
        $sources = \App\Support\Sources::all();
        $names = [];
        $echo = 0;
        foreach ($this->headlines()->get(['id', 'source_key']) as $h) {
            $role = \App\Support\Sources::role($h->source_key);
            if (in_array($role, \App\Support\Sources::ECHO, true)) {
                $echo++;
            } elseif (in_array($role, \App\Support\Sources::FULL, true)) {
                $names[] = $sources[$h->source_key]['name'] ?? $h->source_key;
            }
        }
        foreach ([...$this->facts()->where('tier', '!=', 'data')->pluck('source_name')->all(), ...$this->cards()->pluck('source_name')->all()] as $n) {
            if ($n) {
                $names[] = $n;
            }
        }
        $names = array_values(array_unique(array_filter($names, fn ($n) => stripos((string) $n, 'upstract') === false)));

        return ['outlets' => $names, 'count' => count($names), 'echo' => $echo];
    }
}
