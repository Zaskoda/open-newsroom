<?php

namespace App\Console\Commands;

use App\Models\Location;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * Add a location by name, looked up with Open-Meteo's free geocoder:
 *   php artisan locations:add "Boulder"
 *   php artisan locations:add "Lisbon" --pick=1
 */
class AddLocation extends Command
{
    protected $signature = 'locations:add {name} {--pick= : choose result N without asking} {--home : make it Here}
        {--layer=regular : here | regular | favorite | noticed} {--kind=city : city | hub | community | outdoors | region}
        {--hub= : name of the hub place it relies on} {--country= : ISO country code to narrow the search} {--as= : display name}
        {--aliases= : extra names for news matching, comma-separated}
        {--sports= : what it is known for, comma-separated: kite, windsurf, surf, dive, snow (reported in the broadcast\'s Conditions)}
        {--lat= : place it exactly (skips the name lookup; needs --lon, --tz, --country)} {--lon=} {--tz=} {--region=}';

    protected $description = 'Find a place by name and add it to your locations';

    public function handle(): int
    {
        if ($this->option('lat') !== null) {   // exact position (ski areas, passes, spots the geocoder doesn't know)
            $r = ['name' => $this->argument('name'), 'latitude' => (float) $this->option('lat'), 'longitude' => (float) $this->option('lon'),
                'timezone' => $this->option('tz'), 'country_code' => strtoupper((string) $this->option('country')), 'admin1' => $this->option('region')];

            return $this->save($r);
        }
        $results = Http::withOptions(['force_ip_resolve' => 'v4'])->get('https://geocoding-api.open-meteo.com/v1/search', [
            'name' => $this->argument('name'), 'count' => 8, 'language' => 'en', 'format' => 'json',
        ] + ($this->option('country') ? ['countryCode' => strtoupper($this->option('country'))] : []))->throw()->json('results', []);
        if (! $results) {
            $this->error('No place found with that name.');

            return self::FAILURE;
        }
        $labels = array_map(fn ($r) => sprintf('%s, %s, %s  (%s, pop %s)', $r['name'], $r['admin1'] ?? '-', $r['country_code'] ?? '-',
            $r['timezone'] ?? '?', number_format($r['population'] ?? 0)), $results);
        $index = $this->option('pick') !== null
            ? (int) $this->option('pick') - 1
            : array_search($this->choice('Which one?', $labels, 0), $labels, true);
        $r = $results[$index] ?? null;
        if (! $r) {
            $this->error('Invalid choice.');

            return self::FAILURE;
        }
        return $this->save($r);
    }

    private function save(array $r): int
    {
        $home = $this->option('home') || $this->option('layer') === 'here';
        if ($home) {
            Location::where('layer', 'here')->update(['layer' => 'regular']);
            Location::query()->update(['is_home' => false]);
        }
        $hub = $this->option('hub') ? Location::where('name', $this->option('hub'))->value('id') : null;
        $name = $this->option('as') ?: $r['name'];
        $loc = Location::updateOrCreate(
            ['name' => $name, 'country' => $r['country_code'] ?? null],
            ['region' => $r['admin1'] ?? null, 'latitude' => $r['latitude'], 'longitude' => $r['longitude'], 'timezone' => $r['timezone'],
                'is_home' => $home, 'is_active' => true, 'layer' => $home ? 'here' : $this->option('layer'),
                'kind' => $this->option('kind'), 'hub_id' => $hub, 'aliases' => $this->option('aliases'),
                'sort_order' => (Location::max('sort_order') ?? 0) + 1],
        );
        if ($this->option('sports')) {   // a sports spot: Support/Profiles and the Conditions segment
            $loc->profile = array_replace($loc->profile ?? [], ['sports' => array_values(array_filter(array_map('trim', explode(',', $this->option('sports'))))),
                'spot_sea' => ['lat' => $loc->latitude, 'lon' => $loc->longitude]]);
            $loc->save();
        }
        $this->info("{$loc->name}, {$loc->region}, {$loc->country} · {$loc->layer} / {$loc->kind} · {$loc->timezone} · "
            .round($loc->latitude, 3).', '.round($loc->longitude, 3).' · pop '.number_format($r['population'] ?? 0));

        return self::SUCCESS;
    }
}
