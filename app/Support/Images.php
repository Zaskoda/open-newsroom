<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Images are linked, never downloaded. This finds them and judges them without looking at pixels:
 * size, telltale names (logo, default…), repetition (one source using the same picture everywhere is
 * a placeholder), and the words that come with them (caption, alt text, filename, Wikipedia's description).
 */
class Images
{
    private const JUNK = '/(logo|default|placeholder|avatar|author|byline|icon|sponsor|share[-_]?image|og[-_]?image|fallback|blank|spacer|pixel|badge|favicon|brand)/i';

    /** The best image in an RSS/Atom item: [url, width, height, alt] or null. Media RSS, enclosures, or an <img> in the description. */
    public static function fromFeedItem(\SimpleXMLElement $item): ?array
    {
        $found = [];
        $media = $item->children('http://search.yahoo.com/mrss/');
        foreach ([$media->content, $media->thumbnail, $media->group->content ?? [], $media->group->thumbnail ?? []] as $list) {
            foreach ($list ?? [] as $m) {
                $a = $m->attributes();
                $url = (string) ($a['url'] ?? '');
                $type = (string) ($a['type'] ?? $a['medium'] ?? 'image');
                if ($url && ! str_contains($type, 'video') && ! str_contains($type, 'audio')) {
                    $found[] = [$url, (int) ($a['width'] ?? 0) ?: null, (int) ($a['height'] ?? 0) ?: null,
                        trim(strip_tags((string) ($m->children('http://search.yahoo.com/mrss/')->description ?? $media->description ?? ''))) ?: null];
                }
            }
        }
        foreach ($item->enclosure ?? [] as $e) {
            if (str_starts_with((string) $e['type'], 'image')) {
                $found[] = [(string) $e['url'], null, null, null];
            }
        }
        if (! $found && preg_match('/<img[^>]+src=["\']([^"\']+)["\'][^>]*?(?:alt=["\']([^"\']*)["\'])?/i', (string) ($item->description ?? ''), $m)) {
            $found[] = [html_entity_decode($m[1]), null, null, ($m[2] ?? '') ?: null];
        }
        usort($found, fn ($a, $b) => ($b[1] ?? 0) <=> ($a[1] ?? 0));   // largest first

        return $found ? self::upsize($found[0]) : null;
    }

    /** The page's own sharing image (og:image / twitter:image) and its alt text, from HTML we already fetched. */
    public static function fromHtml(string $html): ?array
    {
        $meta = fn (string $p) => preg_match('/<meta[^>]+(?:property|name)=["\']'.preg_quote($p, '/').'["\'][^>]+content=["\']([^"\']+)["\']/i', $html, $m)
            || preg_match('/<meta[^>]+content=["\']([^"\']+)["\'][^>]+(?:property|name)=["\']'.preg_quote($p, '/').'["\']/i', $html, $m) ? html_entity_decode($m[1]) : null;
        $url = $meta('og:image') ?? $meta('twitter:image');

        return $url ? [$url, (int) $meta('og:image:width') ?: null, (int) $meta('og:image:height') ?: null, $meta('og:image:alt') ?? $meta('twitter:image:alt')] : null;
    }

    /** Ask for a bigger rendition where the CDN's URL says how (BBC). */
    private static function upsize(array $img): array
    {
        if (preg_match('#ichef\.bbci\.co\.uk/(ace/)?(standard|news)/(\d+)/#', $img[0], $m) && (int) $m[3] < 800) {
            $img[0] = str_replace("/{$m[2]}/{$m[3]}/", "/{$m[2]}/976/", $img[0]);
            $img[1] = 976;
            $img[2] = null;
        }

        return $img;
    }

    /** Obvious junk by URL and size alone. */
    public static function junk(?string $url, ?int $w = null, ?int $h = null): bool
    {
        if (! $url || ! preg_match('#^https?://#', $url)) {
            return true;
        }
        $path = parse_url($url, PHP_URL_PATH) ?? '';
        if (preg_match(self::JUNK, $path) || preg_match('/\.(svg|gif|ico)$/i', $path)) {
            return true;
        }
        if (($w && $w < 160) || ($w && $h && ($w / $h > 3.2 || $h / $w > 2.2))) {
            return true;   // tiny, or a banner / a tall strip
        }

        return false;
    }

    /**
     * Will a browser on another site actually show it? A header-only check (cached a day): it must answer,
     * be an image, and not forbid other sites (Cross-Origin-Resource-Policy same-origin/same-site).
     */
    public static function usable(string $url): bool
    {
        return Cache::remember('imgok:'.md5($url), now()->addDay(), function () use ($url) {
            try {
                $r = Http::withUserAgent('Mozilla/5.0 (X11; Linux x86_64; rv:140.0) Gecko/20100101 Firefox/140.0')
                    ->withOptions(['force_ip_resolve' => 'v4', 'allow_redirects' => true])->timeout(8)->connectTimeout(5)->head($url);
                if ($r->status() === 405 || $r->status() === 403) {   // some CDNs refuse HEAD: ask for the first byte instead
                    $r = Http::withUserAgent('Mozilla/5.0 (X11; Linux x86_64; rv:140.0) Gecko/20100101 Firefox/140.0')
                        ->withHeaders(['Range' => 'bytes=0-0'])->timeout(8)->connectTimeout(5)->get($url);
                }
                $corp = strtolower($r->header('Cross-Origin-Resource-Policy'));

                return $r->status() < 400 && str_starts_with(strtolower($r->header('Content-Type')), 'image')
                    && ! in_array($corp, ['same-origin', 'same-site'], true);
            } catch (Throwable) {
                return false;
            }
        });
    }

    /** Words an image comes with: its caption/alt and the words in its file name. */
    public static function words(?string $url, ?string $alt): string
    {
        $file = preg_replace('/\.(jpe?g|png|webp|avif)$/i', '', basename(parse_url((string) $url, PHP_URL_PATH) ?? ''));

        return trim(($alt ?? '').' '.preg_replace('/[-_+%0-9]+/', ' ', urldecode($file)));
    }

    /**
     * A Wikipedia article's lead image with what Commons says about it (description, author, licence),
     * cached for a week. null when the article has no image.
     */
    public static function wikipedia(string $title): ?array
    {
        return Cache::remember('wikiimg:'.md5($title), now()->addDays(7), function () use ($title) {
            try {
                $s = Http::withUserAgent(config('engine.user_agent'))->timeout(15)
                    ->get('https://en.wikipedia.org/api/rest_v1/page/summary/'.rawurlencode(str_replace(' ', '_', $title)))->json();
            } catch (Throwable) {
                return null;
            }
            $thumb = $s['thumbnail']['source'] ?? null;
            if (! $thumb || ($s['type'] ?? '') === 'disambiguation') {
                return false;   // cached as "none"
            }
            $url = ($s['originalimage']['width'] ?? 0) > 800 ? preg_replace('#/(\d+)px-#', '/800px-', $thumb)
                : ($s['originalimage']['source'] ?? $thumb);   // never ask the thumbnail service to enlarge (it refuses)
            $file = urldecode(preg_replace('/\?.*$/', '', basename($s['originalimage']['source'] ?? $thumb)));
            $file = preg_replace('/^\d+px-/', '', $file);
            $meta = [];
            try {
                $pages = Http::withUserAgent(config('engine.user_agent'))->timeout(15)->get('https://commons.wikimedia.org/w/api.php', [
                    'action' => 'query', 'titles' => 'File:'.$file, 'prop' => 'imageinfo', 'iiprop' => 'extmetadata', 'format' => 'json',
                ])->json('query.pages', []);
                $meta = collect($pages)->first()['imageinfo'][0]['extmetadata'] ?? [];
            } catch (Throwable) {
            }
            $clean = fn ($v) => trim(html_entity_decode(strip_tags((string) $v)));

            return ['url' => $url, 'kind' => 'wikipedia', 'title' => $s['title'] ?? $title,
                'alt' => $clean($meta['ImageDescription']['value'] ?? '') ?: ($s['description'] ?? null),
                'credit' => $clean($meta['Artist']['value'] ?? '') ?: 'Wikimedia Commons',
                'licence' => $clean($meta['LicenseShortName']['value'] ?? '') ?: null,
                'credit_url' => 'https://commons.wikimedia.org/wiki/File:'.rawurlencode(str_replace(' ', '_', $file)),
                'page' => $s['content_urls']['desktop']['page'] ?? null];
        }) ?: null;
    }
}
