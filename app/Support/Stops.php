<?php

namespace App\Support;

/**
 * The travelling map that The Rounds and The Long Way Round share (docs/SHOWS-BIBLE.md, "Pictures on the road";
 * the player: resources/js/components/ww/TravelStage.vue, resources/js/lib/travel.ts).
 *
 * Every line of those shows carries a `stop` (where the map is, and what can be shown there) and `cues` (what comes
 * over the map, and from which words of the line). Consecutive lines with the same stop `key` are one visit: the map
 * stays. Between visits the map travels to the next stop (a pin is dropped for a place, a group of places is framed
 * together), and the presenter slides out and back in when the speaker changes or, for a show with one presenter,
 * when the stop's `group` (The Long Way Round: the leg) changes.
 *
 *   stop  {key, kind: place|group|overview|leg, group?, label?, tz?, pins: [{name, lat, lon, temp?, code?}],
 *          cam?: {image, name}, current?: {temp, code, ...}, days?: [...], notes?: [item, ...],
 *          eyebrow?, title?, sub?, items?: [...]}
 *   cues  [{show: map|cam|now|days|notes|list|card, from: words of the line it starts at | null (the line's start)}]
 *
 * Every visit starts and ends on the map: the player holds the first moment of a visit's first line and the last
 * moment of its last line on the map whatever the cues say, so the journey between two places is always seen.
 */
class Stops
{
    /** A pin, or null when the place has no coordinates (then the map stays where it was). */
    public static function pin(string $name, mixed $lat, mixed $lon, mixed $temp = null, mixed $code = null): ?array
    {
        if (! is_numeric($lat) || ! is_numeric($lon)) {
            return null;
        }

        return array_filter(['name' => $name, 'lat' => round((float) $lat, 4), 'lon' => round((float) $lon, 4),
            'temp' => is_numeric($temp) ? round((float) $temp, 1) : null, 'code' => is_numeric($code) ? (int) $code : null], fn ($v) => $v !== null);
    }

    /** One place: a pin dropped and the map centred on it, with what it has to show (webcam, now, days, notable). */
    public static function place(string $key, string $label, mixed $lat, mixed $lon, array $o = []): array
    {
        $pin = self::pin($label, $lat, $lon, $o['current']['temp'] ?? null, $o['current']['code'] ?? null);

        return self::clean(['key' => $key, 'kind' => 'place', 'label' => $label, 'pins' => $pin ? [$pin] : [],
            'group' => $o['group'] ?? null, 'tz' => $o['tz'] ?? null, 'cam' => self::cam($o['cam'] ?? null),
            'current' => $o['current'] ?? null, 'days' => $o['days'] ?? null, 'notes' => $o['notes'] ?? null]);
    }

    /** Several places said in one line: framed together, a pin each. $pins from pin() (nulls dropped). */
    public static function group(string $key, string $heading, array $pins, ?string $group = null): array
    {
        return self::clean(['key' => $key, 'kind' => 'group', 'title' => $heading, 'pins' => array_values(array_filter($pins)), 'group' => $group]);
    }

    /**
     * A title card over the map: 'overview' frames every place of the show (the open, the close); 'leg' frames the
     * places given (a leg of The Long Way Round, its route dashed ahead).
     */
    public static function card(string $key, string $kind, string $eyebrow, string $title, ?string $sub = null, array $items = [], array $pins = [], ?string $group = null): array
    {
        return self::clean(['key' => $key, 'kind' => $kind, 'eyebrow' => $eyebrow, 'title' => $title, 'sub' => $sub, 'items' => $items,
            'pins' => array_values(array_filter($pins)), 'group' => $group]);
    }

    public static function cue(string $show, ?string $from = null): array
    {
        return ['show' => $show, 'from' => $from];
    }

    /** The webcam, or null when there is none (the player then shows the reading instead). */
    private static function cam(?array $cam): ?array
    {
        return ! empty($cam['image']) ? ['image' => $cam['image'], 'name' => $cam['name'] ?? null] : null;
    }

    private static function clean(array $a): array
    {
        return array_filter($a, fn ($v) => $v !== null && $v !== []) + ['pins' => []];
    }
}
