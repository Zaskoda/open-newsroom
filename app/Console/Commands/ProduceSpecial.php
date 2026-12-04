<?php

namespace App\Console\Commands;

use App\Models\Broadcast;
use App\Services\Narrator;
use App\Support\Cast;
use App\Support\Moods;
use App\Support\ShowVoices;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * A special: a one-off edition from a fixed script, voiced and played like any other (show `special`). No model and
 * no data: every word is the script's. Made for the Open Newsroom tour (docs/tour/), usable for any announcement.
 *
 *   php artisan shows:special docs/tour/tour.json --screens=docs/tour/screens
 *
 * The script (JSON): title; brand (the wordmark on screen, else the newsroom's name); dressed (YYYY-MM-DD: the day the
 * set is decorated for, else today's); cast: slot => cast id (config/cast.php); segments: [{key, title?, lines: [{speaker:
 * slot, text, mood?, chyron?, screen?, caption?}]}]. A line's screen is the studio screen beside the speaker: `brand` (the newsroom's
 * card) or the name of an image in --screens (screen.png/.jpg/.webp), copied in beside the audio so the edition
 * carries everything it shows. A missing image falls back to the brand card.
 */
class ProduceSpecial extends Command
{
    protected $signature = 'shows:special {file : the script, JSON} {--screens= : folder of screen images, by name}';

    private ?string $brand = null;

    protected $description = 'Produce a one-off edition from a fixed script (the tour, announcements)';

    public function handle(Narrator $narrator): int
    {
        $script = json_decode((string) @file_get_contents($this->argument('file')), true);
        if (! is_array($script) || empty($script['segments']) || empty($script['cast'])) {
            $this->error('Not a script: need title, cast and segments (see docs/tour/tour.json).');

            return self::FAILURE;
        }
        $this->brand = $script['brand'] ?? null;
        $people = Cast::people();
        $speakers = [];
        foreach ($script['cast'] as $slot => $id) {
            if (! isset($people[$id])) {
                $this->error("No one called '{$id}' in the cast.");

                return self::FAILURE;
            }
            $p = $people[$id];
            $speakers[$slot] = $p + ['avatar' => Cast::pickAvatar($p), 'role' => $slot === 'anchor' ? 'Anchor' : (Cast::roleDefs()[$p['role']]['role'] ?? '')];
        }

        $b = Broadcast::create(['show' => 'special', 'edition' => 'special', 'date' => now(\App\Support\Home::tz())->toDateString(),
            'status' => 'producing', 'data' => array_filter(['title' => $script['title'] ?? 'A special', 'brand' => $script['brand'] ?? null,
                'dressed' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $script['dressed'] ?? '') ? $script['dressed'] : null])]);
        try {
            $disk = Storage::build(['driver' => 'local', 'root' => storage_path("app/broadcast/{$b->id}")]);
            $title = $script['title'] ?? 'A special';
            $segments = [];
            foreach ($script['segments'] as $seg) {
                $lines = [];
                foreach ($seg['lines'] ?? [] as $l) {
                    if (! isset($speakers[$l['speaker'] ?? ''])) {
                        throw new \RuntimeException("Line by '".($l['speaker'] ?? '?')."', who is not in the script's cast.");
                    }
                    $mood = in_array($l['mood'] ?? null, Moods::ALL, true) ? $l['mood'] : null;
                    $lines[] = ShowVoices::line($l['speaker'], trim($l['text']), $l['chyron'] ?? $title, [$this->screen($l['screen'] ?? 'brand', $disk, $b->id, $l['caption'] ?? null)],
                        array_filter(['mood' => $mood, 'kicker' => $title]));
                }
                $segments[] = ['key' => $seg['key'] ?? 'part', 'title' => $seg['title'] ?? $title, 'lines' => $lines];
            }
            $total = ShowVoices::record($b, $segments, $speakers, $narrator);
            $b->update(['segments' => $segments, 'seconds' => $total, 'status' => 'ready', 'model' => 'script']);
            ShowVoices::prune('special', (int) config('shows.shows.special.keep', 20));
            $this->info(sprintf('Special #%d ready: %s, %d seconds. Watch: /shows/%d/watch', $b->id, $title, round($total), $b->id));

            return self::SUCCESS;
        } catch (Throwable $e) {
            $b->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 2000)]);
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }

    /** @var array<string, true> the screens copied in this run */
    private array $copied = [];

    /** The studio screen for a line: the brand card, or the named image copied in beside the edition's audio. */
    private function screen(string $name, $disk, int $id, ?string $caption = null): array
    {
        $dir = $this->option('screens');
        if ($name !== 'brand' && $dir && preg_match('/^[a-z0-9-]+$/', $name)) {
            foreach (['png', 'jpg', 'webp'] as $ext) {
                if (is_file($src = rtrim($dir, '/')."/{$name}.{$ext}")) {
                    $file = "screen-{$name}.{$ext}";
                    // once per run, always fresh: an id can be reused (a new database), and an old file must not stay
                    if (! isset($this->copied[$file])) {
                        $disk->put($file, file_get_contents($src));
                        $this->copied[$file] = true;
                    }

                    return ['type' => 'image', 'image' => ['url' => "/broadcast/{$id}/{$file}"], 'caption' => $caption ?? ucfirst($name)];
                }
            }
            $this->warn("No screen image '{$name}' in {$dir}: the brand card instead.");
        }

        return array_filter(['type' => 'brand', 'name' => $this->brand]);
    }
}
