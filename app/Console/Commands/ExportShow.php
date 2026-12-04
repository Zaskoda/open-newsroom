<?php

namespace App\Console\Commands;

use App\Models\Broadcast;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

/**
 * One edition as a static site: the real player (the watch page in static mode: no polling, no calls home, nothing
 * personal), only the built files it loads, its audio and screens. Served from anywhere (GitHub Pages: the tour);
 * played in the visitor's browser behind the usual "Watch with sound" button.
 *
 *   php artisan shows:export 111 /tmp/tour --base=/open-newsroom/tour/ --video=/srv/media/shows/Specials/open-newsroom-tour-small.mp4
 *
 * --base is the path the folder is served under (the built files' imports are absolute). --video copies an MP4 in
 * beside it (video.mp4) for a "Download video" link.
 */
class ExportShow extends Command
{
    protected $signature = 'shows:export {broadcast : the edition\'s id} {dir : an empty or new folder}
        {--base=/ : the path it is served under, e.g. /open-newsroom/tour/} {--video= : an MP4 to put beside it as video.mp4}';

    protected $description = 'Save one edition as a static site (the player, its files, audio and screens)';

    public function handle(Kernel $kernel): int
    {
        $b = Broadcast::find($this->argument('broadcast'));
        if (! $b || $b->status !== 'ready') {
            $this->error('No ready broadcast with that id.');

            return self::FAILURE;
        }
        $dir = rtrim($this->argument('dir'), '/');
        if (is_dir($dir) && count(scandir($dir)) > 2) {
            $this->error("{$dir} is not empty.");

            return self::FAILURE;
        }
        $base = '/'.trim((string) $this->option('base'), '/').'/';
        $base = $base === '//' ? '/' : $base;

        $res = $kernel->handle(Request::create("/shows/{$b->id}/watch", 'GET', ['static' => '1']));
        if ($res->getStatusCode() !== 200) {
            $this->error('The watch page answered '.$res->getStatusCode());

            return self::FAILURE;
        }
        $html = (string) $res->getContent();
        @mkdir("{$dir}/build/assets", 0775, true);
        @mkdir("{$dir}/media", 0775, true);

        // the page's data: its address is the folder's (Inertia writes it into the address bar), the media are local
        $html = preg_replace_callback('#(<script data-page="app" type="application/json">)(.*?)(</script>)#s', function ($m) use ($b, $base) {
            $page = json_decode($m[2], true);
            $page['url'] = $base;
            $page['props']['name'] = $b->data['brand'] ?? $page['props']['name'] ?? null;
            $json = json_encode($page, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);

            return $m[1].str_replace("/broadcast/{$b->id}/", "{$base}media/", $json).$m[3];
        }, $html, 1);
        $html = preg_replace('#<title>.*?</title>#s', '<title>'.e($b->title()).'</title>', $html, 1);
        $html = preg_replace('#(?:https?://[^/"\')\s]+)?/build/#', "{$base}build/", $html);
        $html = str_replace(['href="/favicon.svg"', 'href="/apple-touch-icon.png"'], ["href=\"{$base}favicon.svg\"", "href=\"{$base}apple-touch-icon.png\""], $html);
        file_put_contents("{$dir}/index.html", $html);

        // the built files this page loads: its entries and what they import, never the other pages
        $manifest = json_decode((string) file_get_contents(public_path('build/manifest.json')), true);
        $files = [];
        $walk = function (string $key, bool $dynamic) use (&$walk, &$files, $manifest) {
            $e = $manifest[$key] ?? null;
            if (! $e || isset($files[$e['file']])) {
                return;
            }
            $files[$e['file']] = true;
            foreach ([...($e['css'] ?? []), ...($e['assets'] ?? [])] as $f) {
                $files[$f] = true;
            }
            foreach ([...($e['imports'] ?? []), ...($dynamic ? ($e['dynamicImports'] ?? []) : [])] as $k) {
                $walk($k, $dynamic);
            }
        };
        $walk('resources/js/app.ts', false);   // app.ts can load every page: not its dynamic imports
        $walk('resources/css/app.css', false);
        $walk('resources/js/pages/KioskBroadcast.vue', true);
        preg_match_all('#'.preg_quote($base, '#').'build/(assets/[^"\')\s]+)#', $html, $m);   // fonts and the like
        foreach ($m[1] as $f) {
            $files[$f] = true;
        }
        $bytes = 0;
        foreach (array_keys($files) as $f) {
            if (! is_file($src = public_path("build/{$f}"))) {
                continue;
            }
            $body = (string) file_get_contents($src);
            if (preg_match('/\.(js|css)$/', $f)) {
                $body = str_replace('/build/', "{$base}build/", $body);
            }
            @mkdir(dirname("{$dir}/build/{$f}"), 0775, true);
            $bytes += file_put_contents("{$dir}/build/{$f}", $body);
        }
        foreach (['favicon.svg', 'apple-touch-icon.png'] as $f) {
            if (is_file(public_path($f))) {
                copy(public_path($f), "{$dir}/{$f}");
            }
        }
        foreach (glob(storage_path("app/broadcast/{$b->id}/*")) ?: [] as $f) {
            copy($f, "{$dir}/media/".basename($f));
            $bytes += filesize($f);
        }
        if ($video = $this->option('video')) {
            if (! is_file($video)) {
                $this->warn("No video at {$video}: left out.");
            } else {
                copy($video, "{$dir}/video.mp4");
                $bytes += filesize($video);
            }
        }
        $this->info(sprintf('Saved %s to %s: %d built files, %.1f MB in all. Serve the folder at %s.', $b->title(), $dir, count($files), $bytes / 1048576, $base));

        return self::SUCCESS;
    }
}
