<?php

namespace App\Console\Commands;

use App\Models\Location;
use Illuminate\Console\Command;

/**
 * Apply the hand-checked webcam list in the pack's webcams.json (packs/<name>/webcams.json) to the locations:
 *   php artisan locations:webcams --dry     show what would change
 *   php artisan locations:webcams           apply it
 *
 * The file: { "<place name>": [ {name, image, source, distance_km, credit, verified}, … ], "_remove": { "<place name>": [url, …] } }
 * (keys starting with "_" other than "_remove" are notes and are ignored).
 * Per place it merges: existing webcams stay unless their URL is in that place's "_remove" list; new ones are appended;
 * nothing is added twice (same image URL). Entries carry source "manual" so `webcams:find` keeps them.
 */
class ImportWebcams extends Command
{
    protected $signature = 'locations:webcams {--dry : only print what would change} {--file= : another JSON file (default: packs/<name>/webcams.json)}';

    protected $description = 'Merge the verified webcam list (packs/<name>/webcams.json) into the locations';

    public function handle(): int
    {
        $file = $this->option('file') ?: \App\Support\Pack::path('webcams.json');
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (! is_array($data)) {
            $this->error("Cannot read a JSON object from {$file}.");

            return self::FAILURE;
        }
        $remove = array_map(fn ($urls) => array_map([$this, 'key'], (array) $urls), (array) ($data['_remove'] ?? []));
        $names = array_unique(array_merge(array_filter(array_keys($data), fn ($k) => ! str_starts_with($k, '_')), array_keys($remove)));
        $dry = (bool) $this->option('dry');
        $changed = 0;

        foreach ($names as $name) {
            $loc = Location::where('name', $name)->first();
            if (! $loc) {
                $this->warn("{$name}: no location with this exact name, skipped.");

                continue;
            }
            $gone = $remove[$name] ?? [];
            $old = array_values($loc->webcams ?? []);
            $isGone = fn ($c) => in_array($this->key($c['image'] ?? ''), $gone, true);
            $kept = array_values(array_filter($old, fn ($c) => ! $isGone($c)));
            $dropped = array_values(array_filter($old, $isGone));
            $seen = array_map(fn ($c) => $this->key($c['image'] ?? ''), $kept);
            $added = [];
            foreach ((array) ($data[$name] ?? []) as $cam) {
                if (empty($cam['image']) || empty($cam['name']) || in_array($this->key($cam['image']), $seen, true)) {
                    continue;
                }
                $seen[] = $this->key($cam['image']);
                $added[] = ['source' => 'manual', 'distance_km' => null, ...$cam];
            }
            if (! $added && ! $dropped) {
                $this->line("{$name}: unchanged (".count($old).')');

                continue;
            }
            $changed++;
            $this->line(sprintf('<info>%s</info>: %d -> %d webcam(s)', $name, count($old), count($kept) + count($added)));
            foreach ($dropped as $c) {
                $this->line('   - '.($c['name'] ?? '?').'  '.$c['image']);
            }
            foreach ($added as $c) {
                $this->line('   + '.$c['name'].'  '.$c['image']);
            }
            if (! $dry) {
                $loc->update(['webcams' => [...$kept, ...$added]]);
            }
        }
        $this->info(($dry ? 'Dry run: ' : '').$changed.' location(s) '.($dry ? 'would change' : 'changed').'.');

        return self::SUCCESS;
    }

    private function key(string $url): string
    {
        return rtrim(trim($url), '/');
    }
}
