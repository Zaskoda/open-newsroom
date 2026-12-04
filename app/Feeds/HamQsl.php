<?php

namespace App\Feeds;

use App\Models\Metric;
use App\Models\Snapshot;
use Illuminate\Support\Carbon;

/** HamQSL (N0NBH) solar data + calculated HF/VHF band conditions, in one small XML file. */
class HamQsl extends Fetcher
{
    public function fetch(): int
    {
        $d = $this->xml($this->get()->body())->solardata;
        $bands = [];
        foreach ($d->calculatedconditions->band as $b) {
            $bands[(string) $b['name']][(string) $b['time']] = (string) $b;   // "80m-40m" => [day => Good, night => Fair]
        }
        $vhf = [];
        foreach ($d->calculatedvhfconditions->phenomenon as $p) {
            $vhf[] = ['name' => (string) $p['name'], 'location' => (string) $p['location'], 'status' => (string) $p];
        }
        $num = fn ($v) => is_numeric(trim((string) $v)) ? (float) trim((string) $v) : null;
        $updated = Carbon::parse(trim((string) $d->updated), 'UTC');
        $data = [
            'updated' => $updated->toIso8601String(),
            'solar_flux' => $num($d->solarflux), 'a_index' => $num($d->aindex), 'k_index' => $num($d->kindex),
            'sunspots' => $num($d->sunspots), 'xray' => trim((string) $d->xray),
            'solar_wind' => $num($d->solarwind), 'magnetic_field' => $num($d->magneticfield),
            'geomag_field' => trim((string) $d->geomagfield), 'signal_noise' => trim((string) $d->signalnoise),
            'aurora' => $num($d->aurora), 'bands' => $bands, 'vhf' => $vhf,
        ];
        $changed = Snapshot::get($this->key, 'current')?->data['updated'] !== $data['updated'];
        Snapshot::put($this->key, 'current', $data);
        foreach (['solar_flux', 'a_index', 'k_index', 'sunspots'] as $m) {
            if ($data[$m] !== null) {
                Metric::record($this->key, $m, $data[$m], $updated);
            }
        }

        return $changed ? 1 : 0;
    }
}
