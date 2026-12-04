<?php

namespace App\Feeds;

use Illuminate\Support\Carbon;

/** Mexico's National Seismological Service (UNAM): every Mexican quake it locates, small ones included. Spanish; translated here. */
class SsnMexico extends Fetcher
{
    use Quakes;

    private const DIR = ['NORESTE' => 'NE', 'NOROESTE' => 'NW', 'SURESTE' => 'SE', 'SUROESTE' => 'SW', 'NORTE' => 'N', 'SUR' => 'S', 'ESTE' => 'E', 'OESTE' => 'W'];

    private const STATES = ['CHIS' => 'Chiapas', 'OAX' => 'Oaxaca', 'GRO' => 'Guerrero', 'MICH' => 'Michoacán', 'JAL' => 'Jalisco', 'COL' => 'Colima',
        'VER' => 'Veracruz', 'PUE' => 'Puebla', 'BC' => 'Baja California', 'BCS' => 'Baja California Sur', 'SON' => 'Sonora', 'SIN' => 'Sinaloa',
        'NAY' => 'Nayarit', 'CDMX' => 'Mexico City', 'MEX' => 'State of Mexico', 'TAB' => 'Tabasco', 'CAMP' => 'Campeche', 'YUC' => 'Yucatán',
        'QR' => 'Quintana Roo', 'CHIH' => 'Chihuahua', 'COAH' => 'Coahuila', 'NL' => 'Nuevo León', 'TAMS' => 'Tamaulipas', 'HGO' => 'Hidalgo',
        'MOR' => 'Morelos', 'TLAX' => 'Tlaxcala', 'QRO' => 'Querétaro', 'GTO' => 'Guanajuato', 'SLP' => 'San Luis Potosí', 'ZAC' => 'Zacatecas',
        'DGO' => 'Durango', 'AGS' => 'Aguascalientes'];

    public function fetch(): int
    {
        $xml = $this->xml($this->get()->body());
        $new = 0;
        foreach ($xml->channel->item as $item) {
            $geo = $item->children('http://www.w3.org/2003/01/geo/wgs84_pos#');
            $lat = (float) $geo->lat;
            $lon = (float) $geo->long;
            $desc = html_entity_decode((string) $item->description);
            if (! preg_match('/^\s*([\d.]+),\s*(.+)$/u', trim((string) $item->title), $t) || ! preg_match('/Fecha:\s*([\d-]+ [\d:]+)/', $desc, $d)) {
                continue;
            }
            $mag = (float) $t[1];
            $at = Carbon::parse($d[1], 'America/Mexico_City')->utc();
            $depth = preg_match('/Profundidad:\s*([\d.]+)/', $desc, $m) ? (float) $m[1] : null;
            if ($this->knownQuake($lat, $lon, $at)) {
                continue;
            }
            $new += $this->upsertEvent(sha1($at->toIso8601String().$lat.$lon), [
                'kind' => 'earthquake', 'title' => 'M '.$mag.' - '.$this->english($t[2]), 'magnitude' => $mag,
                'severity' => match (true) { $mag >= 7 => 3, $mag >= 6 => 2, $mag >= 4.5 => 1, default => 0 },
                'latitude' => $lat, 'longitude' => $lon, 'occurred_at' => $at, 'url' => 'http://www.ssn.unam.mx/',
                'data' => ['place' => $this->english($t[2]), 'depth_km' => $depth, 'agency' => 'SSN Mexico'],
            ]);
        }

        return $new;
    }

    /** "88 km al SUROESTE de  ARRIAGA , CHIS" → "88 km SW of Arriaga, Chiapas" */
    private function english(string $s): string
    {
        $s = preg_replace('/\s+/', ' ', trim($s));
        if (! preg_match('/^(\d+) km al (\w+) de (.+?)\s*,\s*([A-Z]+)$/u', $s, $m)) {
            return $s;
        }

        return "{$m[1]} km ".(self::DIR[$m[2]] ?? $m[2]).' of '.mb_convert_case(mb_strtolower($m[3]), MB_CASE_TITLE).', '.(self::STATES[$m[4]] ?? $m[4]);
    }
}
