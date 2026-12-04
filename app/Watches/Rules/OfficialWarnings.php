<?php

namespace App\Watches\Rules;

use App\Models\Location;
use App\Models\Snapshot;
use App\Watches\Watches;

/**
 * Official warnings (NWS, SMN Mexico, tsunami centres) at the owner's places. These are the only watches that may be
 * urgent from day one. Severity and place decide the level (see check()). Tsunami messages: urgent when
 * they mention a coast one of the places is on, heads-up otherwise.
 */
class OfficialWarnings
{
    private const TSUNAMI_COASTS = ['mexico', 'gulf', 'caribbean', 'california', 'oregon', 'washington', 'pacific coast', 'atlantic', 'yucat'];

    /**
     * Where the owner is: severe/extreme urgent, moderate heads-up · a Regular: extreme urgent, severe heads-up, moderate quiet.
     * (Support\Health asks this too: an urgent one is already said aloud by Watches\Escalate, so it is not said twice.)
     */
    public static function levelFor(bool $here, int $lv): string
    {
        return $here ? ($lv >= 3 ? 'urgent' : 'heads_up') : ($lv >= 4 ? 'urgent' : ($lv >= 3 ? 'heads_up' : 'quiet'));
    }

    public function check(Watches $w): void
    {
        $places = Location::watched()->get()->keyBy('id');
        foreach (Snapshot::get('warnings', 'active')?->data ?? [] as $a) {
            $loc = $places[$a['location_id'] ?? 0] ?? null;
            $tsunami = str_contains(strtolower($a['source'] ?? ''), 'tsunami');
            if ($tsunami) {
                $text = strtolower(($a['headline'] ?? '').' '.($a['summary'] ?? ''));
                $near = collect(self::TSUNAMI_COASTS)->first(fn ($c) => str_contains($text, $c));
                $warning = ($a['level'] ?? 0) >= 4;
                $w->raise('official:'.$a['id'], 'tsunami', $near && $warning ? 'urgent' : 'heads_up', $a['headline'] ?? $a['event'], [
                    'detail' => $a['summary'] ?? null, 'official' => true, 'confidence' => 'official', 'url' => $a['url'] ?? null,
                    'why' => $near ? "It mentions the {$near} coast; check the places on it" : 'Official tsunami message; no coast of yours named',
                    'data' => ['source' => $a['source'] ?? null, 'expires' => $a['expires'] ?? null], 'grace_minutes' => 60]);

                continue;
            }
            if (! $loc || ($a['level'] ?? 0) < 2) {
                continue;
            }
            $level = self::levelFor($loc->layer === 'here', (int) $a['level']);
            $w->raise('official:'.$a['id'], 'weather_warning', $level, "{$a['event']} · {$loc->name}", [
                'detail' => $a['headline'] ?? null, 'official' => true, 'confidence' => 'official', 'location_id' => $loc->id,
                'latitude' => $loc->latitude, 'longitude' => $loc->longitude, 'url' => $a['url'] ?? null,
                'why' => "Issued for {$loc->name}".($a['area'] ? " ({$a['area']})" : ''),
                'data' => ['source' => $a['source'] ?? null, 'expires' => $a['expires'] ?? null], 'grace_minutes' => 60]);
        }
    }
}
