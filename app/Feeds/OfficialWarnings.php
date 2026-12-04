<?php

namespace App\Feeds;

use App\Models\Location;
use App\Models\Snapshot;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Official warnings in CAP form (the Common Alerting Protocol that national agencies publish,
 * and that WMO's Alert Hub collects):
 *   - US National Weather Service: active alerts at each US location, plus Extreme ones anywhere in the US
 *   - Mexico SMN/CONAGUA: national warnings (matched to home's state)
 *   - Tsunami warning centres (Pacific + US/Canada): warnings/advisories only, not "information statements"
 * Stored as one snapshot of what is active now. level: 4 extreme · 3 severe · 2 moderate · 1 minor.
 */
class OfficialWarnings extends Fetcher
{
    private const LEVEL = ['extreme' => 4, 'severe' => 3, 'moderate' => 2, 'minor' => 1];

    /** Spanish SMN event words → English (the writer model translates anything left). */
    private const ES = ['aviso de ' => '', 'lluvias' => 'heavy rain', 'ciclón tropical' => 'tropical cyclone', 'frente frío' => 'cold front',
        'temperaturas máximas' => 'extreme heat', 'temperaturas mínimas' => 'extreme cold', 'temperaturas' => 'temperatures',
        'viento' => 'wind', 'oleaje' => 'high surf', 'nieve' => 'snow', 'heladas' => 'frost', 'polvo' => 'dust', 'onda tropical' => 'tropical wave',
        'norte' => 'norther (strong north wind)', 'tormentas' => 'storms'];

    private const MX_STATES = ['AGS' => 'Aguascalientes', 'BCS' => 'Baja California Sur', 'BC' => 'Baja California', 'CAMP' => 'Campeche',
        'CHIS' => 'Chiapas', 'CHIH' => 'Chihuahua', 'CDMX' => 'Mexico City', 'COAH' => 'Coahuila', 'COL' => 'Colima', 'DGO' => 'Durango',
        'GTO' => 'Guanajuato', 'GRO' => 'Guerrero', 'HGO' => 'Hidalgo', 'JAL' => 'Jalisco', 'EDOMEX' => 'State of Mexico', 'MEX' => 'State of Mexico',
        'MICH' => 'Michoacán', 'MOR' => 'Morelos', 'NAY' => 'Nayarit', 'NL' => 'Nuevo León', 'OAX' => 'Oaxaca', 'PUE' => 'Puebla',
        'QROO' => 'Quintana Roo', 'QRO' => 'Querétaro', 'SLP' => 'San Luis Potosí', 'SIN' => 'Sinaloa', 'SON' => 'Sonora', 'TAB' => 'Tabasco',
        'TAMPS' => 'Tamaulipas', 'TLAX' => 'Tlaxcala', 'VER' => 'Veracruz', 'YUC' => 'Yucatán', 'ZAC' => 'Zacatecas'];

    public function fetch(): int
    {
        $alerts = array_merge($this->nws(), $this->smn(), $this->tsunami());
        $alerts = array_values(array_filter($alerts, fn ($a) => ! $a['expires'] || Carbon::parse($a['expires'])->isFuture()));
        usort($alerts, fn ($a, $b) => [$b['location_id'] !== null, $b['level']] <=> [$a['location_id'] !== null, $a['level']]);
        Snapshot::put($this->key, 'active', $alerts);

        return count($alerts);
    }

    private function nws(): array
    {
        $out = [];
        $add = function (array $features, ?int $locationId) use (&$out) {
            foreach ($features as $f) {
                $p = $f['properties'];
                if (($p['status'] ?? 'Actual') !== 'Actual' || isset($out[$p['id']])) {
                    continue;
                }
                $out[$p['id']] = ['id' => $p['id'], 'source' => 'US National Weather Service', 'country' => 'US',
                    'event' => $p['event'], 'level' => self::LEVEL[strtolower($p['severity'] ?? '')] ?? 1,
                    'urgency' => $p['urgency'] ?? null, 'headline' => $p['headline'] ?? $p['event'],
                    'area' => mb_strimwidth($p['areaDesc'] ?? '', 0, 160, '…'),
                    'summary' => mb_strimwidth(trim(preg_replace('/\s+/', ' ', $p['description'] ?? '')), 0, 400, '…'),
                    'starts' => $p['onset'] ?? $p['effective'] ?? null, 'expires' => $p['ends'] ?? $p['expires'] ?? null,
                    'location_id' => $locationId, 'url' => 'https://alerts.weather.gov', 'language' => 'en'];
            }
        };
        foreach (Location::watched()->where('country', 'US')->get() as $loc) {   // Here + Regulars in the US
            try {
                $add($this->get('https://api.weather.gov/alerts/active', ['point' => round($loc->latitude, 4).','.round($loc->longitude, 4)])
                    ->json('features', []), $loc->id);
            } catch (Throwable) {
            }
        }
        $add($this->get('https://api.weather.gov/alerts/active', ['severity' => 'Extreme', 'status' => 'actual'])->json('features', []), null);

        return array_values($out);
    }

    private function smn(): array
    {
        // watched Mexican places, matched to warnings by their state's name (Here first)
        $mx = Location::watched()->where('country', 'MX')->get();
        $norm = fn ($s) => preg_replace('/\p{Mn}+/u', '', \Normalizer::normalize(mb_strtolower((string) $s), \Normalizer::FORM_D));
        $placeFor = fn (string $area) => $mx->first(fn ($l) => $l->region && str_contains($norm($area), $norm($l->region)))?->id;
        try {
            $feed = $this->xml($this->get('https://smn.conagua.gob.mx/tools/PHP/feedsmn/cap.php')->body());
        } catch (Throwable) {
            return [];
        }
        $links = [];
        foreach ($feed->entry as $e) {
            $links[(string) $e->id] = (string) $e->link['href'];
        }
        $links = array_slice($links, 0, 20, true);
        $caps = Http::pool(fn (Pool $pool) => collect($links)->map(fn ($url, $id) => $pool->as($id)
            ->withOptions(['force_ip_resolve' => 'v4'])->timeout(20)->get($url))->all());
        $out = [];
        foreach ($caps as $id => $res) {
            try {
                $cap = $this->xml($res->body());
                $info = $cap->info;
                $areas = [];
                foreach ($info->area as $a) {
                    $areas[] = trim((string) $a->areaDesc);
                }
                $area = implode(', ', array_map(fn ($a) => preg_replace_callback('/\b[A-Z]{2,6}\b/',
                    fn ($m) => self::MX_STATES[$m[0]] ?? $m[0], $a), $areas));
                $event = trim((string) $info->event);
                $out[] = ['id' => $id, 'source' => 'Mexico SMN/CONAGUA', 'country' => 'MX', 'event' => $event,
                    'event_en' => ucfirst(trim(str_ireplace(array_keys(self::ES), array_values(self::ES), mb_strtolower($event)))),
                    'level' => self::LEVEL[strtolower((string) $info->severity)] ?? 1, 'urgency' => (string) $info->urgency,
                    'headline' => trim((string) $info->headline), 'area' => $area,
                    'summary' => mb_strimwidth(trim(preg_replace('/\s+/', ' ', (string) $info->description)), 0, 400, '…'),
                    'starts' => (string) $info->onset ?: (string) $info->effective ?: null, 'expires' => (string) $info->expires ?: null,
                    'location_id' => $placeFor($area),
                    'url' => 'https://smn.conagua.gob.mx/es/', 'language' => 'es'];
            } catch (Throwable) {
            }
        }

        return $out;
    }

    private function tsunami(): array
    {
        $out = [];
        foreach (['https://tsunami.gov/events/xml/PHEBAtom.xml' => 'Pacific Tsunami Warning Center',
            'https://tsunami.gov/events/xml/PAAQAtom.xml' => 'US National Tsunami Warning Center'] as $url => $source) {
            try {
                $feed = $this->xml($this->get($url)->body());
            } catch (Throwable) {
                continue;
            }
            foreach ($feed->entry as $e) {
                $title = trim(preg_replace('/\s+/', ' ', (string) $e->title));
                $updated = Carbon::parse((string) $e->updated);
                if (! preg_match('/\b(WARNING|ADVISORY|THREAT)\b/i', $title) || preg_match('/\bCANCEL/i', $title) || $updated->lt(now()->subDay())) {
                    continue;
                }
                $summary = trim(preg_replace('/\s+/', ' ', strip_tags(html_entity_decode((string) $e->summary))));
                $out[] = ['id' => (string) $e->id, 'source' => $source, 'country' => null, 'event' => ucwords(strtolower($title)),
                    'level' => preg_match('/WARNING/i', $title) ? 4 : 3, 'urgency' => 'Immediate', 'headline' => $title,
                    'area' => mb_strimwidth($summary, 0, 120, '…'), 'summary' => mb_strimwidth($summary, 0, 400, '…'),
                    'starts' => $updated->toIso8601String(), 'expires' => $updated->copy()->addHours(12)->toIso8601String(),
                    'location_id' => null, 'url' => 'https://www.tsunami.gov', 'language' => 'en'];
            }
        }

        return $out;
    }
}
