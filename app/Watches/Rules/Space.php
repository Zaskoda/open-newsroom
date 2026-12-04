<?php

namespace App\Watches\Rules;

use App\Support\Series;
use App\Watches\Watches;

/** Geomagnetic storms (planetary Kp): Kp 7+ (G3, strong) is a heads-up: HF radio and GPS degrade, aurora far south. */
class Space
{
    public function check(Watches $w): void
    {
        $this->solarWind($w);
        $this->cmes($w);
        $this->aurora($w);
        $this->asteroids($w);
        $kp = Series::latest('kp_index');
        if (! $kp || $kp->observed_at->lt(now()->subHours(6)) || $kp->value < 7) {
            return;
        }
        $g = $kp->value >= 9 ? 'G5' : ($kp->value >= 8 ? 'G4' : 'G3');
        $w->raise('space:kp', 'space', 'heads_up', sprintf('Geomagnetic storm %s (Kp %.1f)', $g, $kp->value), [
            'detail' => 'HF radio and GPS may be degraded; aurora may be visible much further south than usual.',
            'confidence' => 'measured', 'url' => 'https://www.swpc.noaa.gov/', 'why' => 'Ham radio, GPS and the night sky',
            'data' => ['kp' => $kp->value], 'grace_minutes' => 180]);
    }

    /** Fast solar wind with a strongly southward field: a storm is likely within the hour. */
    private function solarWind(Watches $w): void
    {
        $bz = Series::latest('sw_bz');
        $v = Series::latest('sw_speed');
        if ($bz && $v && $bz->observed_at->gt(now()->subMinutes(30)) && $bz->value <= -10 && $v->value >= 500) {
            $w->raise('space:wind', 'space', 'heads_up', sprintf('Solar wind is driving a storm: %d km/s, Bz %.0f nT', $v->value, $bz->value), [
                'detail' => 'Fast solar wind with a strongly southward magnetic field: geomagnetic storming is likely within the hour.',
                'why' => 'HF radio, GPS, and a chance of aurora further south', 'confidence' => 'measured', 'url' => 'https://www.swpc.noaa.gov/products/real-time-solar-wind', 'grace_minutes' => 60]);
        }
    }

    /** A coronal mass ejection predicted to reach Earth in the next 3 days. */
    private function cmes(Watches $w): void
    {
        foreach (\App\Models\Snapshot::get('donki', 'cmes')?->data['arrivals'] ?? [] as $a) {
            $at = \Illuminate\Support\Carbon::createFromTimestamp($a['arrival']);
            if ($at->lt(now()->subHours(12)) || $at->gt(now()->addDays(3))) {
                continue;
            }
            $kp = $a['kp'][1] ?? $a['kp'][0] ?? null;
            $w->raise('space:cme:'.$a['arrival'], 'space', 'heads_up', ($a['glancing'] ? 'A CME may graze Earth ' : 'A CME is predicted to reach Earth ').$at->diffForHumans(), [
                'detail' => 'NASA\'s model: '.$at->utc()->format('D j M, H:i').' UTC'.($kp ? sprintf(', Kp up to %d', $kp) : '').'. Arrival times are uncertain by ±7 hours.',
                'why' => 'Expect poor HF radio and possible aurora; GPS may be less accurate', 'confidence' => 'measured', 'url' => $a['url'],
                'data' => ['arrival' => $a['arrival'], 'kp' => $kp], 'grace_minutes' => 240]);
        }
    }

    /** A good chance of seeing aurora from one of the owner's places (an opportunity, not a danger). */
    private function aurora(Watches $w): void
    {
        foreach (\App\Models\Location::watched()->get() as $loc) {
            $p = Series::latest('aurora', $loc->id);
            if ($p && $p->observed_at->gt(now()->subHour()) && $p->value >= 30) {
                $w->raise("space:aurora:{$loc->id}", 'space', 'heads_up', sprintf('Aurora may be visible from %s (%d%% chance nearby)', $loc->name, $p->value), [
                    'detail' => 'Look north after dark, away from city lights.', 'why' => 'An opportunity', 'confidence' => 'measured', 'location_id' => $loc->id,
                    'url' => 'https://www.swpc.noaa.gov/products/aurora-30-minute-forecast', 'grace_minutes' => 60]);
            }
        }
    }

    /** An asteroid passing closer than the Moon in the next 3 days (a curiosity). */
    private function asteroids(Watches $w): void
    {
        foreach (\App\Models\Snapshot::get('jpl', 'small_bodies')?->data['close'] ?? [] as $a) {
            if ($a['ld'] < 1 && $a['at'] <= now()->addDays(3)->getTimestamp() && $a['at'] >= now()->subDay()->getTimestamp()) {
                $w->raise('space:neo:'.$a['name'], 'space', 'quiet', sprintf('Asteroid %s (~%d m) passes at %.1f lunar distances', $a['name'], $a['size_m'], $a['ld']), [
                    'why' => 'Closer than the Moon; no danger', 'confidence' => 'measured', 'url' => 'https://cneos.jpl.nasa.gov/ca/', 'grace_minutes' => 60 * 24]);
            }
        }
    }
}
