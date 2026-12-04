<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * The date an event HAPPENED, from what a model or a feed gives: an ISO date ("2026-11-23"), checked
 * against when it was reported. An event can't happen after it was published, and anything more than
 * 30 days before is more likely a misread (an anniversary, a background date) than the event itself.
 */
class EventDate
{
    public static function clean(?string $date, ?CarbonInterface $published): ?string
    {
        if (! $date || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($date))) {
            return null;
        }
        try {
            $d = CarbonImmutable::parse(trim($date))->startOfDay();
        } catch (\Throwable) {
            return null;
        }
        $ref = $published ? CarbonImmutable::instance($published) : CarbonImmutable::now();
        if ($d->gt($ref->addDay()->startOfDay()) || $d->lt($ref->subDays(30))) {
            return null;
        }

        return $d->toDateString();
    }
}
