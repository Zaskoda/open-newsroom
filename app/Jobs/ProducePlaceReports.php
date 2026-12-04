<?php

namespace App\Jobs;

use App\Models\Broadcast;
use App\Models\Location;
use App\Services\DashboardData;
use App\Services\Narrator;
use App\Support\Notify;
use App\Support\Cast;
use App\Support\PlaceReports;
use App\Support\Say;
use App\Support\ShowVoices;
use App\Support\Stops;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * The Rounds for one news edition (docs/SHOWS-BIBLE.md): the first host's open (segment `places`, the key the news
 * player's rundown already knows), Here and each Regular by its own
 * reporter (Support/PlaceReports), quiet places joined, the last host's close. Stored as a broadcast with show
 * 'places' and parent_id the news edition; the player plays it after the news. No model: data and voices only.
 * After the evening edition it hands on to The Long Way Round (ProduceLongWay).
 *
 *   ProducePlaceReports::dispatchSync($newsId)
 */
class ProducePlaceReports implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 1800;

    public function __construct(public int $parentId)
    {
        $this->onQueue('default');
    }

    public function uniqueId(): string
    {
        return 'places-'.$this->parentId;
    }

    public function handle(DashboardData $data, Narrator $narrator): void
    {
        $parent = Broadcast::find($this->parentId);
        $places = PlaceReports::places();
        if (! $parent || $parent->status !== 'ready' || ! $places) {
            return;
        }
        $b = Broadcast::create(['show' => 'places', 'parent_id' => $parent->id, 'edition' => $parent->edition, 'date' => $parent->date]);
        try {
            $tz = \App\Support\Home::tz();
            $folded = PlaceReports::folded();
            $facts = [];
            $hosts = [];
            $saidSpots = [];
            foreach ($places as $i => $loc) {
                $with = $i === 0 && $loc->is_home ? $folded : [];
                $facts[$loc->id] = PlaceReports::facts($loc, $data, $with);
                $hosts[$loc->id] = PlaceReports::hostFor($loc);
                // the conditions at this place's own spots (surf, wind, diving, snow), said by its host after the rest
                $ids = [$loc->id, ...array_map(fn ($l) => $l->id, $with)];
                if ($c = \App\Support\Spots::report($ids, [], '')) {
                    $facts[$loc->id]['conditions'] = $c;
                    $saidSpots = [...$saidSpots, ...$c['ids']];
                }
            }
            // spots at places that have no report of their own: one short part before the close
            $otherSpots = \App\Support\Spots::report(null, $saidSpots);
            $part = ['overnight' => 'night', 'morning' => 'morning', 'midday' => 'afternoon', 'evening' => 'evening'][$parent->edition] ?? 'evening';
            $last = Broadcast::where('show', 'places')->where('id', '<', $b->id)->latest('id')->first()?->data['open'] ?? null;
            $plan = PlaceReports::plan(array_values($facts), now($tz)->format('l'), $part, $parent->edition === config('shows.shows.long-way.after', 'evening'), $last);

            // one speaker per host and place (a host can report from two places, each with its own role)
            $speakers = [];
            $speakerFor = function (int $id) use (&$speakers, $hosts, $facts) {
                $host = $hosts[$id];
                $key = 'host:'.$host['id'].':'.$id;
                $speakers[$key] ??= array_merge($host, ['avatar' => Cast::pickAvatar($host), 'role' => 'Reporting from '.$facts[$id]['label']]);

                return $key;
            };
            $title = config('shows.shows.places.title', 'The Rounds');
            $first = array_key_first($facts);
            $lastSpeaker = $speakerFor($first);
            $segments = [];
            // every line carries where the travelling map is and what comes over it (Support/Stops)
            $stopOf = fn (array $p) => Stops::place('place-'.$p['id'], $p['label'], $p['lat'], $p['lon'], ['tz' => $p['tz'], 'cam' => $p['cam'],
                'current' => $p['current'], 'days' => $p['days'], 'notes' => array_column($p['notes'], 'item')]);
            foreach ($plan as $e) {
                $cues = PlaceReports::cues($e, $e['ids'] && $e['kind'] !== 'open' ? $facts[$e['ids'][0]] : []);
                if ($e['kind'] === 'open') {
                    $p = $facts[$first];
                    $stop = Stops::card('rounds-open', 'overview', $title, now($tz)->format('l').' '.$part,
                        $e['n'].' '.($e['n'] === 1 ? 'place' : 'places').' · '.($e['k'] ?: 'none').' with something to say');
                    $segments[] = ['key' => 'places', 'title' => $title, 'lines' => [ShowVoices::line($speakerFor($first), $e['text'], $title,
                        [['type' => 'list', 'heading' => $title, 'items' => array_map(fn ($id) => $facts[$id]['label'], $e['ids'])]],
                        ['topics' => ['weather'], 'kicker' => $title, 'mood' => 'warm', 'place' => $p['set'], 'stop' => $stop, 'cues' => $cues['text']])]];

                    continue;
                }
                if ($e['kind'] === 'close' && $otherSpots) {
                    $pins = array_map(fn ($x) => Stops::pin($x['name'], $x['lat'], $x['lon']), $otherSpots['pins']);
                    $stop = Stops::card('spots', 'leg', 'Conditions', 'At the spots', null, $otherSpots['items'], $pins);
                    $segments[] = ['key' => 'spots', 'title' => 'Conditions at the spots', 'place' => true, 'lines' => [ShowVoices::line($lastSpeaker, $otherSpots['text'], 'Conditions at the spots',
                        [['type' => 'list', 'heading' => 'Conditions at the spots', 'items' => $otherSpots['items']]],
                        ['topics' => ['sea'], 'kicker' => 'Conditions', 'mood' => 'warm', 'stop' => $stop, 'cues' => [Stops::cue('card')]])]];
                }
                if ($e['kind'] === 'close') {
                    $said = collect($plan)->where('kind', 'place')->filter(fn ($x) => $x['notes'])->map(fn ($x) => $facts[$x['ids'][0]]['label'])->values()->all();
                    $stop = Stops::card('rounds-close', 'overview', $title, $said ? 'With something to say' : 'Nothing to report', null, $said);
                    $segments[] = ['key' => 'places-close', 'title' => $title, 'place' => true, 'lines' => [ShowVoices::line($lastSpeaker, $e['text'], $title,
                        [['type' => 'list', 'heading' => $title, 'items' => $said ?: ['Nothing to report']]],
                        ['kicker' => $title, 'mood' => 'warm', 'stop' => $stop, 'cues' => $cues['text']])]];

                    continue;
                }
                $p = $facts[$e['ids'][0]];
                $speaker = $lastSpeaker = $speakerFor($p['id']);
                $kicker = $p['label'].' · '.now($p['tz'])->format('g:i a');
                $extra = ['topics' => ['weather'], 'tags' => $p['clothes'], 'kicker' => $kicker, 'mood' => 'warm', 'place' => $p['set']];
                if ($e['kind'] === 'quiet') {
                    $run = array_map(fn ($id) => $facts[$id], $e['ids']);
                    $names = array_column($run, 'label');
                    $stop = Stops::group('quiet-'.implode('-', $e['ids']), 'Nothing to report',
                        array_map(fn ($x) => Stops::pin($x['label'], $x['lat'], $x['lon'], $x['temp'], $x['code']), $run));
                    $segments[] = ['key' => 'quiet-'.implode('-', $e['ids']), 'title' => implode(', ', $names), 'place' => true, 'place_ids' => $e['ids'],
                        'lines' => [ShowVoices::line($speaker, $e['text'], Say::list($names), [['type' => 'list', 'heading' => 'Nothing to report',
                            'items' => array_map(fn ($x) => $x['label'].' · '.round($x['temp']).'° '.Say::sky($x['code']), $run),
                            'pins' => array_map(fn ($x) => ['name' => $x['label'], 'lat' => $x['lat'], 'lon' => $x['lon']], $run)] + $p['side']],
                            $extra + ['stop' => $stop, 'cues' => $cues['text']])]];

                    continue;
                }
                $stop = $stopOf($p);
                $lines = [ShowVoices::line($speaker, $e['text'], $p['label'], [['type' => 'weather', 'place' => $p['label'], 'current' => $p['current'],
                    'days' => $p['days'], 'tz' => $p['tz']] + $p['side']], $extra + ['stop' => $stop, 'cues' => $cues['text']])];                if ($e['notes']) {
                    $lines[] = ShowVoices::line($speaker, $e['notes'], 'Around '.$p['label'], [['type' => 'list', 'heading' => 'Around '.$p['label'],
                        'items' => array_column($p['notes'], 'item')] + $p['side']], ['topics' => ['local'], 'mood' => 'concerned', 'stop' => $stop, 'cues' => $cues['notes']] + $extra);
                }
                if (! empty($e['local'])) {   // what is going on there (news, coming up, a holiday): its items over the map
                    $lines[] = ShowVoices::line($speaker, $e['local'], 'Around '.$p['label'], [['type' => 'list', 'heading' => 'Around '.$p['label'],
                        'items' => $e['local_items']] + $p['side']], ['topics' => ['local'], 'stop' => array_merge($stop, ['notes' => array_slice($e['local_items'], 0, 3)]),
                            'cues' => [Stops::cue('notes')]] + $extra);
                }
                if (! empty($e['conditions'])) {   // its spots: the same visit, the conditions over the map as its notes
                    $c = $p['conditions'];
                    $lines[] = ShowVoices::line($speaker, $e['conditions'], 'Conditions · '.$p['label'], [['type' => 'list', 'heading' => 'Conditions · '.$p['label'],
                        'items' => $c['items']] + $p['side']], ['topics' => ['sea'], 'stop' => array_merge($stop, ['notes' => array_slice($c['items'], 0, 3)]),
                            'cues' => [Stops::cue('notes')]] + $extra);
                }
                $segments[] = ['key' => 'place-'.$p['id'], 'title' => $p['label'], 'place' => true, 'place_id' => $p['id'], 'lines' => $lines];
            }

            $total = ShowVoices::record($b, $segments, $speakers, $narrator, $parent->edition === 'overnight' ? 0.94 : 1.0);
            $open = collect($plan)->firstWhere('kind', 'open')['open'] ?? null;
            $b->update(['segments' => $segments, 'seconds' => $total, 'status' => 'ready', 'model' => 'data',
                'data' => ['open' => $open, 'place_ids' => array_keys($facts), 'folded' => array_map(fn ($l) => $l->id, $folded)]]);
            Notify::ready(config('shows.shows.places.title', 'The Rounds'), false);   // a banner, not spoken: it follows every edition
        } catch (Throwable $e) {
            $b->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 2000)]);
            Notify::failed(config('shows.shows.places.title', 'The Rounds'), $e->getMessage());
            throw $e;
        }
        // the evening Rounds hand on to The Long Way Round ("Stay for the long way round.")
        if ($parent->edition === config('shows.shows.long-way.after', 'evening')) {
            ProduceLongWay::dispatch($parent->id);
        }
    }
}
