<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * One specific thing established about a story, from a named source (see the migration). Facts are the record;
 * the story's "what we know" is the telling. A headline alone never makes a fact: it is only a sign of coverage.
 */
class StoryFact extends Model
{
    protected $guarded = [];

    public const TIERS = ['article' => 'read in the article', 'summary' => 'from the outlet\'s own summary', 'data' => 'measured'];

    /** Keep a fact once per story: the same words in another order or case are the same fact. */
    public static function fingerprint(string $text): string
    {
        $w = array_filter(array_map(fn ($x) => trim($x, '.'), preg_split('/[^\p{L}\p{N}.]+/u', mb_strtolower(Str::ascii($text)))), fn ($x) => mb_strlen($x) > 2 || is_numeric($x));
        sort($w);

        return sha1(implode(' ', $w));
    }

    public static function record(int $storyId, string $text, array $more = []): ?self
    {
        $text = trim(preg_replace('/\s+/', ' ', $text));
        if (mb_strlen($text) < 15) {
            return null;
        }

        return self::firstOrCreate(['story_id' => $storyId, 'fingerprint' => self::fingerprint($text)], ['text' => Str::limit($text, 390, '…')] + $more);
    }

    /** One line for a prompt: the fact, who says it when it is a claim, and where it comes from (a measurement says so). */
    public function line(): string
    {
        $from = $this->tier === 'data' ? ' [measured'.($this->source_name ? " by {$this->source_name}" : '').']' : ($this->source_name ? " [{$this->source_name}]" : '');

        return $this->text.($this->claimed_by ? " (claimed by {$this->claimed_by})" : '').$from;
    }
}
