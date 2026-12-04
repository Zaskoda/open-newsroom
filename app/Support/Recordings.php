<?php

namespace App\Support;

use App\Models\Broadcast;
use Carbon\Carbon;

/**
 * What the recorder (recorder/record.mjs) should record besides the News (which keeps its own /broadcasts.json):
 * read from the registry (config/shows.php), served as GET /shows.json (routes/shows.php).
 *
 *   On the Hour     every ready hourly broadcast → "<newsroom> On the Hour", S{year}E{day of year × 24 + hour}
 *   The Grand Tour  the evening Rounds then The Long Way Round, one video → "<newsroom> Places", S{year}E{day of year}
 *
 * Day of year counts from 1 (1 January = 1). Each item says how to play it (`watch`, one take: the player plays the
 * parts in turn with a two-second card between) and its parts (`parts[].watch`, for the fallback of one recording
 * per part joined by the recorder). `audio` is every voice file in playing order (all parts, one list): the
 * player's `WW-LINE i ms` counts lines through the whole take.
 */
class Recordings
{
    /** The Jellyfin file name (no extension) and episode number of an item. */
    public static function hourlyName(string $date, int $hour): array
    {
        $d = Carbon::parse($date);
        $ep = $d->dayOfYear * 24 + $hour;
        $series = config('shows.shows.hourly.series');

        return [$ep, sprintf('%s - S%sE%04d - %s %02dh', $series, $d->format('Y'), $ep, $d->toDateString(), $hour)];
    }

    public static function tourName(string $date): array
    {
        $d = Carbon::parse($date);
        $ep = $d->dayOfYear;
        $r = config('shows.recordings.tour');

        return [$ep, sprintf('%s - S%sE%03d - %s %s', $r['series'], $d->format('Y'), $ep, $d->toDateString(), $r['title'])];
    }

    /** Everything recordable now, newest first. */
    public static function all(): array
    {
        return array_merge(self::tours(), self::hourlies());
    }

    public static function hourlies(int $n = 6): array
    {
        $show = config('shows.shows.hourly');

        return Broadcast::where('show', 'hourly')->where('status', 'ready')->latest('id')->limit($n)->get()->map(function ($b) use ($show) {
            $hour = (int) $b->edition;
            [$ep, $name] = self::hourlyName($b->date->toDateString(), $hour);
            $part = self::part($b);
            $items = collect($b->segments ?? [])->flatMap(fn ($s) => $s['lines'])->filter(fn ($l) => ($l['visuals'][0]['type'] ?? null) === 'hour-item')
                ->map(fn ($l) => $l['visuals'][0]['title'])->values()->all();

            return ['uid' => "hourly-{$b->id}", 'show' => 'hourly', 'series' => $show['series'], 'keep' => $show['keep'],
                'season' => $b->date->format('Y'), 'episode' => $ep, 'name' => $name, 'date' => $b->date->toDateString(),
                'title' => sprintf('%s, %02d:00', $b->date->format('l j F'), $hour), 'plot' => implode(' ', $items),
                'seconds' => $part['seconds'], 'watch' => $part['watch'], 'audio' => $part['audio'], 'parts' => [$part], 'card' => null];
        })->all();
    }

    /** The Grand Tour: for each evening Rounds that has its Long Way Round ready. */
    public static function tours(int $n = 3): array
    {
        $r = config('shows.recordings.tour');
        [$first, $second] = $r['parts'];

        // the evening's by rule; `?tour_edition=morning` on /shows.json offers another edition's pair (a test or a re-take by hand)
        $edition = in_array(request('tour_edition'), ['overnight', 'morning', 'midday', 'evening'], true) ? request('tour_edition') : config('shows.shows.long-way.after', 'evening');

        return Broadcast::where('show', $first)->where('status', 'ready')->where('edition', $edition)
            ->latest('id')->limit($n)->get()->map(function ($rounds) use ($r, $second) {
                $long = Broadcast::where('show', $second)->where('status', 'ready')->where('parent_id', $rounds->parent_id)->latest('id')->first();
                if (! $long) {
                    return null;
                }
                $date = $rounds->date->toDateString();
                [$ep, $name] = self::tourName($date);
                $a = self::part($rounds);
                $b = self::part($long);

                return ['uid' => "tour-{$rounds->id}-{$long->id}", 'show' => 'tour', 'series' => $r['series'], 'keep' => $r['keep'],
                    'season' => $rounds->date->format('Y'), 'episode' => $ep, 'name' => $name, 'date' => $date,
                    'title' => $rounds->date->format('l j F').': '.$r['title'],
                    'plot' => 'The Rounds, then The Long Way Round: '.implode(', ', $long->data['said'] ?? []).'.',
                    'seconds' => $a['seconds'] + 2 + $b['seconds'],
                    'watch' => "/shows/{$rounds->id}/watch?record=1&then={$long->id}",
                    'audio' => array_merge($a['audio'], $b['audio']), 'parts' => [$a, $b],
                    'card' => ['title' => config('shows.shows.long-way.title'), 'seconds' => 2]];
            })->filter()->values()->all();
    }

    /** One broadcast as the recorder plays it alone. */
    public static function part(Broadcast $b): array
    {
        $p = $b->present();

        return ['id' => $b->id, 'show' => $b->show, 'title' => $b->title(), 'seconds' => $p['seconds'], 'watch' => "/shows/{$b->id}/watch?record=1",
            'audio' => collect($p['segments'])->flatMap(fn ($s) => $s['lines'])->pluck('url')->values()->all()];
    }
}
