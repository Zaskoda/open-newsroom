<?php

namespace App\Feeds;

use App\Models\Snapshot;
use Illuminate\Support\Carbon;

/**
 * NASA DONKI: coronal mass ejections (CMEs) and the WSA-Enlil model's predicted arrival at Earth. A CME arriving is
 * the main cause of strong geomagnetic storms (radio blackouts, GPS errors, aurora far south). Uses NASA_API_KEY
 * (DEMO_KEY works, rate-limited: polled every 3 hours).
 */
class Donki extends Fetcher
{
    public function fetch(): int
    {
        $key = config('engine.nasa_api_key') ?: 'DEMO_KEY';
        $q = ['startDate' => now()->subDays(7)->toDateString(), 'endDate' => now()->toDateString(), 'api_key' => $key];
        $cmes = collect($this->get('https://api.nasa.gov/DONKI/CMEAnalysis', $q + ['mostAccurateOnly' => 'true'])->json() ?? [])
            ->map(fn ($c) => ['id' => $c['associatedCMEID'] ?? null, 'at' => $c['time21_5'] ?? null, 'speed' => $c['speed'] ?? null,
                'half_angle' => $c['halfAngle'] ?? null, 'type' => $c['type'] ?? null, 'note' => mb_strimwidth($c['note'] ?? '', 0, 240, '…'),
                'url' => $c['associatedCMELink'] ?? null])->filter(fn ($c) => $c['id'])->unique('id')->values();
        $arrivals = [];
        foreach ($this->get('https://api.nasa.gov/DONKI/WSAEnlilSimulations', $q)->json() ?? [] as $sim) {
            if (! ($sim['isEarthGB'] ?? false) || empty($sim['estimatedShockArrivalTime'])) {
                continue;
            }
            $arrivals[] = ['arrival' => Carbon::parse($sim['estimatedShockArrivalTime'])->getTimestamp(), 'kp' => [$sim['kp_18'] ?? null, $sim['kp_90'] ?? null],
                'cmes' => array_column($sim['cmeInputs'] ?? [], 'cmeid'), 'url' => $sim['link'] ?? null, 'glancing' => (bool) ($sim['isEarthMinorImpact'] ?? false)];
        }
        Snapshot::put($this->key, 'cmes', ['cmes' => $cmes->sortByDesc('at')->take(10)->values()->all(),
            'arrivals' => collect($arrivals)->sortBy('arrival')->unique('arrival')->values()->all()]);

        return $cmes->count();
    }
}
