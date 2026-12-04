<?php

namespace App\Support;

use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The readable text of a news article: its paragraphs, without menus, ads and footers.
 * Returns null when the page can't be fetched or has too little text (paywalls, video pages).
 */
class ArticleText
{
    /** The sharing image (og:image) of the last page read by get(): [url, w, h, alt] or null. */
    public static ?array $lastImage = null;

    public static function get(string $url, int $max = 6000): ?string
    {
        self::$lastImage = null;
        try {
            $res = Http::withUserAgent('Mozilla/5.0 (X11; Linux x86_64; rv:140.0) Gecko/20100101 Firefox/140.0')
                ->withOptions(['force_ip_resolve' => 'v4'])->timeout(15)->connectTimeout(8)->get($url);
            if (! $res->ok() || ! str_contains($res->header('Content-Type'), 'html')) {
                return null;
            }
            self::$lastImage = \App\Support\Images::fromHtml($res->body());
            $prev = libxml_use_internal_errors(true);
            $doc = new DOMDocument;
            $doc->loadHTML('<?xml encoding="utf-8"?>'.$res->body(), LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR);
            libxml_use_internal_errors($prev);
            $x = new DOMXPath($doc);
            foreach ($x->query('//script|//style|//nav|//header|//footer|//aside|//form|//figcaption') as $n) {
                $n->parentNode?->removeChild($n);
            }
            $root = $x->query('//article')->item(0) ?? $x->query('//main')->item(0) ?? $doc;
            $paras = [];
            foreach ($x->query('.//p', $root) as $p) {
                $t = trim(preg_replace('/\s+/u', ' ', $p->textContent));
                if (mb_strlen($t) >= 60 && ! preg_match('/cookie|subscribe|newsletter|sign up|all rights reserved|©/i', $t)) {
                    $paras[] = $t;
                }
            }
            $text = implode("\n", array_unique($paras));

            return mb_strlen($text) >= 400 ? mb_substr($text, 0, $max) : null;
        } catch (Throwable) {
            return null;
        }
    }
}
