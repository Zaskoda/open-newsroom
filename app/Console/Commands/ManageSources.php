<?php

namespace App\Console\Commands;

use App\Feeds\JsonHeadlines;
use App\Feeds\Rss;
use App\Models\Source;
use App\Support\Sources;
use Illuminate\Console\Command;

/**
 * The newsroom's sources from the command line (the admin page comes later). The pack's list is the base; what is
 * changed here is kept in the `sources` table over it (Support\Sources::all), so a pack update never undoes it.
 *
 *   php artisan sources                                  list every source: on/off, where it comes from, health
 *   php artisan sources add <key> rss <url> --name="BBC World" --category=news --every=15
 *   php artisan sources off <key> | on <key>             switch one off or on (keeps its definition)
 *   php artisan sources remove <key>                     a source you added: gone; a pack source: taken away
 *   php artisan sources reset <key>                      back to the pack's own definition
 *   php artisan sources types                            the feed types `add` takes
 */
class ManageSources extends Command
{
    protected $signature = 'sources {action=list : list | add | on | off | remove | reset | types} {key?} {type?} {url?}
        {--name= : the name shown and said} {--category=news : news, local, tech, science, cyber, official, …}
        {--every=60 : minutes between fetches} {--role= : firsthand | reporting | curated | aggregator | social | attention | data}
        {--max=30 : most items kept a fetch}';

    protected $description = 'List, add, switch on or off, and remove the newsroom\'s sources';

    /** Feed types a source can be added as, by name: the generic ones (the specialised feeds come with packs). */
    public const TYPES = [
        'rss' => [Rss::class, 'an RSS or Atom feed (url)'],
        'json' => [JsonHeadlines::class, 'a JSON API of headlines (url; field mapping in the definition: items, fields)'],
    ];

    public function handle(): int
    {
        $key = (string) $this->argument('key');
        if ($this->argument('action') !== 'list' && $this->argument('action') !== 'types' && $key === '') {
            $this->error('Which source? Give its key (php artisan sources lists them).');

            return self::FAILURE;
        }
        $done = match ($this->argument('action')) {
            'list' => $this->list(),
            'types' => $this->types(),
            'add' => $this->add($key),
            'on', 'off' => $this->switch($key, $this->argument('action') === 'on'),
            'remove' => $this->remove($key),
            'reset' => $this->reset($key),
            default => $this->error('Unknown action: '.$this->argument('action')) ?? false,
        };
        Sources::flush();

        return $done === false ? self::FAILURE : self::SUCCESS;
    }

    private function list(): bool
    {
        $rows = Source::all()->keyBy('key');
        // a source not fetched yet has no row: on or off as the pack says, health "new"
        $this->table(['key', 'name', 'category', 'every', 'on', 'from', 'health'], collect(Sources::all())->map(fn ($s, $k) => [
            $k, mb_strimwidth($s['name'], 0, 48, '…'), $s['category'], ($s['poll_minutes'] ?? 60).' min',
            ($rows->get($k)?->enabled ?? ! ($s['off'] ?? false)) ? 'on' : 'off', ($rows->get($k)?->origin ?? 'pack') === 'user' ? 'you' : 'pack',
            $rows->get($k)?->health() ?? 'new',
        ])->values()->all());
        $removed = $rows->where('origin', 'removed')->keys();
        if ($removed->isNotEmpty()) {
            $this->line('Taken away from the pack\'s list: '.$removed->implode(', ').' (sources reset <key> brings one back)');
        }

        return true;
    }

    private function types(): bool
    {
        foreach (self::TYPES as $name => [$class, $about]) {
            $this->line(sprintf('  <info>%-6s</info> %s', $name, $about));
        }

        return true;
    }

    private function add(string $key): bool
    {
        $type = (string) $this->argument('type');
        $url = (string) $this->argument('url');
        if (! preg_match('/^[a-z0-9_]{2,40}$/', $key)) {
            $this->error('A key is 2 to 40 lowercase letters, digits or underscores (e.g. rss_bbc_world).');

            return false;
        }
        if (! isset(self::TYPES[$type])) {
            $this->error("Unknown type '{$type}'. Types: ".implode(', ', array_keys(self::TYPES)));

            return false;
        }
        if (! filter_var($url, FILTER_VALIDATE_URL) || ! preg_match('#^https?://#', $url)) {
            $this->error('Give the feed\'s address, starting http:// or https://.');

            return false;
        }
        $definition = array_filter(['class' => self::TYPES[$type][0], 'name' => $this->option('name') ?: $key,
            'category' => $this->option('category'), 'poll_minutes' => max(5, (int) $this->option('every')), 'url' => $url,
            'max_items' => max(1, (int) $this->option('max')), 'role' => $this->option('role') ?: null], fn ($v) => $v !== null);
        $replaces = Sources::get($key) !== null;
        Source::updateOrCreate(['key' => $key], ['name' => $definition['name'], 'category' => $definition['category'],
            'poll_minutes' => $definition['poll_minutes'], 'enabled' => true, 'origin' => 'user', 'definition' => json_encode($definition)]);
        $this->info(($replaces ? 'Replaced' : 'Added')." {$key}: {$definition['name']}, every {$definition['poll_minutes']} minutes. "
            ."Try it now: php artisan feeds:poll {$key}");

        return true;
    }

    private function switch(string $key, bool $on): bool
    {
        if (! Sources::get($key)) {
            $this->error("No source '{$key}'.");

            return false;
        }
        $s = Sources::get($key);
        Source::updateOrCreate(['key' => $key], ['name' => $s['name'], 'category' => $s['category'], 'poll_minutes' => $s['poll_minutes'] ?? 60, 'enabled' => $on]);
        $this->info("{$key} is ".($on ? 'on' : 'off').'.');

        return true;
    }

    private function remove(string $key): bool
    {
        $row = Source::where('key', $key)->first();
        $inPack = array_key_exists($key, (array) config('engine.sources', []));
        if (! $inPack && ! $row) {
            $this->error("No source '{$key}'.");

            return false;
        }
        if ($inPack) {
            Source::updateOrCreate(['key' => $key], ['name' => config("engine.sources.{$key}.name"), 'category' => config("engine.sources.{$key}.category"),
                'poll_minutes' => config("engine.sources.{$key}.poll_minutes", 60), 'enabled' => false, 'origin' => 'removed', 'definition' => null]);
            $this->info("{$key} is taken away (it is the pack's: sources reset {$key} brings it back). Its past items stay.");
        } else {
            $row->delete();
            $this->info("{$key} is removed. Its past items stay.");
        }

        return true;
    }

    private function reset(string $key): bool
    {
        if (! array_key_exists($key, (array) config('engine.sources', []))) {
            $this->error("'{$key}' is not one of the pack's sources (remove takes away one you added).");

            return false;
        }
        Source::where('key', $key)->update(['origin' => 'pack', 'definition' => null, 'enabled' => true]);
        $this->info("{$key} is the pack's again, and on.");

        return true;
    }
}
