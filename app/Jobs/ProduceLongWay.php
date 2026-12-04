<?php

namespace App\Jobs;

use App\Models\Broadcast;
use App\Models\Location;
use App\Services\DashboardData;
use App\Services\Narrator;
use App\Support\Notify;
use App\Support\Cast;
use App\Support\LongWay;
use App\Support\ShowVoices;
use App\Support\Stops;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * The Long Way Round (docs/SHOWS-BIBLE.md): once a day, after the evening Rounds (dispatched by ProducePlaceReports),
 * every active place in the layers of config('shows.shows.long-way.layers') that The Rounds did not just cover, in five
 * legs, by Wanda Lust (Support/LongWay). Stored as a broadcast with show 'long-way' and parent_id the evening news
 * edition (pruned with it). No model: data and voices only.
 *
 *   ProduceLongWay::dispatchSync($eveningNewsId)      (null: the newest news edition)
 */
class ProduceLongWay implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 3600;

    public int $tries = 1;

    public function __construct(public ?int $parentId = null)
    {
        $this->onQueue('default');
    }

    public function uniqueId(): string
    {
        return 'long-way-'.($this->parentId ?? 'latest');
    }

    public function handle(DashboardData $data, Narrator $narrator): void
    {
        $parent = $this->parentId ? Broadcast::find($this->parentId) : Broadcast::where('show', 'news')->where('status', 'ready')->latest('id')->first();
        if (! $parent || Broadcast::where('show', 'long-way')->where('parent_id', $parent->id)->where('status', 'ready')->exists()) {
            return;
        }
        // minus any place The Rounds covered this evening
        $rounds = Broadcast::where('show', 'places')->where('parent_id', $parent->id)->latest('id')->first();
        $covered = array_merge($rounds?->data['place_ids'] ?? [], $rounds?->data['folded'] ?? []);
        $places = Location::ordered()->whereIn('layer', config('shows.shows.long-way.layers', ['favorite', 'noticed']))
            ->whereNotIn('id', $covered)->get();
        if ($places->isEmpty()) {
            return;
        }
        $b = Broadcast::create(['show' => 'long-way', 'parent_id' => $parent->id, 'edition' => $parent->edition, 'date' => $parent->date]);
        try {
            $facts = $places->mapWithKeys(fn ($l) => [$l->id => LongWay::facts($l, $data)])->all();
            $script = LongWay::script(array_values($facts));
            $legs = LongWay::legs(array_values($facts));
            $names = LongWay::legNames();
            $host = Cast::people()[config('shows.shows.long-way.presenter', 'wanda')] ?? collect(Cast::people())->firstWhere('slot', 'field');
            $speakers = ['host' => $host + ['avatar' => Cast::pickAvatar($host), 'role' => config('shows.shows.long-way.title')]];
            $title = config('shows.shows.long-way.title', 'The Long Way Round');

            // the route of a leg: its places west to east, those already spoken marked done, the one spoken now at `at`
            $done = [];
            $route = function (?string $leg, array $ids = []) use ($legs, &$done) {
                $ps = $leg ? ($legs[$leg] ?? []) : array_merge(...array_values($legs));
                $at = count($ids) === 1 ? array_search($ids[0], array_column($ps, 'id'), true) : false;

                return ['type' => 'route', 'leg' => $leg, 'at' => $at === false ? null : $at,
                    'places' => array_map(fn ($p) => ['name' => $p['name'], 'lat' => $p['lat'], 'lon' => $p['lon'],
                        'done' => isset($done[$p['id']]), 'now' => in_array($p['id'], $ids, true)], $ps)];
            };
            // where the travelling map is on each line, and what comes over it (Support/Stops); the presenter
            // re-enters at each leg (the stop's group)
            $legKeys = array_keys($legs);
            $pinsOf = fn (array $ps) => array_map(fn ($p) => Stops::pin($p['name'], $p['lat'], $p['lon'], $p['temp'], $p['code']), $ps);
            $saidList = function (array $said) {
                return count($said) > 8 ? [...array_slice($said, 0, 7), 'and '.(count($said) - 7).' more'] : $said;
            };
            $segments = [['key' => 'open', 'title' => $title, 'lines' => []]];
            foreach ($script as $l) {
                $leg = $l['leg'];
                $card = $leg ? ['type' => 'leg', 'leg' => $leg, 'title' => $names[$leg] ?? $leg] : null;
                $extra = ['topics' => ['travel'], 'kicker' => $leg ? $title.' · '.($names[$leg] ?? $leg) : $title, 'mood' => 'warm',
                    'cues' => LongWay::cues($l, $l['kind'] === 'place' ? $facts[$l['ids'][0]] : [])];
                switch ($l['kind']) {
                    case 'open':
                        $n = count($facts);
                        $extra['stop'] = Stops::card('long-way-open', 'overview', $title, $n.' '.($n === 1 ? 'place' : 'places'),
                            implode(' · ', array_map(fn ($k) => $names[$k] ?? $k, $legKeys)), [], [], $leg);
                        $segments[0]['lines'][] = ShowVoices::line('host', $l['text'], $title, [$route(null), $card], $extra);
                        break;
                    case 'leg':
                        $extra['stop'] = Stops::card('leg-'.$leg, 'leg', 'Leg '.(array_search($leg, $legKeys, true) + 1).' of '.count($legKeys),
                            $names[$leg] ?? $leg, null, [], $pinsOf($legs[$leg] ?? []), $leg);
                        $segments[] = ['key' => 'leg-'.$leg, 'title' => $names[$leg] ?? $leg, 'leg' => $leg, 'lines' => [
                            ShowVoices::line('host', $l['text'], $names[$leg] ?? $leg, [$card, $route($leg)], $extra)]];
                        break;
                    case 'place':
                    case 'bundle':
                        if (count($segments) === 1) {   // the first leg's places follow the open
                            $segments[] = ['key' => 'leg-'.$leg, 'title' => $names[$leg] ?? $leg, 'leg' => $leg, 'lines' => []];
                        }
                        $p = $facts[$l['ids'][0]];
                        $v = $route($leg, $l['ids']);
                        if ($l['kind'] === 'place' && $p['cam']) {
                            $v['cam'] = $p['cam'];
                        }
                        $extra['stop'] = $l['kind'] === 'place'
                            ? Stops::place('long-way-'.$p['id'], $p['name'], $p['lat'], $p['lon'], ['group' => $leg, 'tz' => $p['tz'], 'cam' => $p['cam'],
                                'current' => $p['temp'] !== null ? ['temp' => $p['temp'], 'code' => $p['code']] : null, 'notes' => ($l['items'] ?? []) ?: null])
                            : Stops::group('long-way-'.$leg.'-'.implode('-', $l['ids']), str_starts_with($l['text'], 'The mountains are bare') ? 'Nothing to report'
                                : ucfirst(LongWay::LEG_WORDS[$leg][3] ?? 'nothing unusual'), $pinsOf(array_map(fn ($id) => $facts[$id], $l['ids'])), $leg);
                        $segments[count($segments) - 1]['lines'][] = ShowVoices::line('host', $l['text'], $l['kind'] === 'place' ? $p['name'] : ($names[$leg] ?? $leg), [$v],
                            $extra + ['place_ids' => $l['ids']]);
                        foreach ($l['ids'] as $id) {
                            $done[$id] = true;
                        }
                        break;
                    case 'close':
                        $extra['stop'] = Stops::card('long-way-close', 'overview', $title, $l['said'] ? 'With something to say' : 'All quiet', null, $saidList($l['said']));
                        $segments[] = ['key' => 'close', 'title' => $title, 'lines' => [ShowVoices::line('host', $l['text'], $title,
                            [$route(null), ['type' => 'list', 'heading' => 'With something to say', 'items' => $l['said'] ?: ['All quiet']]], $extra)]];
                        break;
                }
            }
            $total = ShowVoices::record($b, $segments, $speakers, $narrator);
            $b->update(['segments' => $segments, 'seconds' => $total, 'status' => 'ready', 'model' => 'data',
                'data' => ['place_ids' => array_keys($facts), 'said' => end($script)['said'] ?? []]]);
            Notify::ready(config('shows.shows.long-way.title', 'The Long Way Round'));
        } catch (Throwable $e) {
            $b->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 2000)]);
            Notify::failed(config('shows.shows.long-way.title', 'The Long Way Round'), $e->getMessage());
            throw $e;
        }
    }
}
