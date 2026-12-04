<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The text of one article, kept a short while (see the migration). `from`: page = we fetched and extracted it,
 * feed = the outlet sent the whole text in its feed. One per headline.
 */
class Article extends Model
{
    use Concerns\StoresUtc;

    protected $guarded = [];

    protected $casts = ['published_at' => 'datetime'];

    /** Keep a text for a headline if it is long enough to be an article and not just a teaser. */
    public static function keep(Headline $h, ?string $text, string $from): ?self
    {
        $text = trim((string) $text);
        if (mb_strlen($text) < config('engine.articles.min_chars', 700)) {
            return null;
        }
        $have = self::where('headline_id', $h->id)->first();
        if ($have && ($have->from === 'page' || $from === 'feed') && mb_strlen($have->text) >= mb_strlen($text)) {
            return $have;   // a fetched page is not replaced by a shorter text
        }

        return self::updateOrCreate(['headline_id' => $h->id], ['source_key' => $h->source_key, 'title' => mb_substr($h->englishTitle(), 0, 390), 'url' => $h->url,
            'text' => mb_substr($text, 0, 30000), 'words' => str_word_count($text), 'from' => $from, 'published_at' => $h->published_at]);
    }

    public function headline()
    {
        return $this->belongsTo(Headline::class);
    }
}
