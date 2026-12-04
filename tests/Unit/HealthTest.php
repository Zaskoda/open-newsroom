<?php

use App\Support\Health;
use Carbon\Carbon;

const TZ = 'America/Regina';
const EDITIONS = ['overnight' => '02:00', 'morning' => '06:30', 'midday' => '13:00', 'evening' => '19:30'];

/** Unix seconds for a Riverton wall-clock time. */
function at(string $local): int
{
    return Carbon::parse($local, TZ)->getTimestamp();
}

function keys(array $messages): array
{
    return array_map(fn ($m) => ($m['clear'] ?? false ? 'clear ' : '').($m['key'] ?? $m['title']), $messages);
}

function editionsIn(array $broadcasts = [], bool $model = true, bool $busy = false, bool $on = true): array
{
    return ['tz' => TZ, 'editions' => EDITIONS, 'broadcasts' => $broadcasts, 'model' => $model, 'busy' => $busy, 'on' => $on];
}

beforeEach(fn () => config(['app.url' => 'http://ww.test']));

// --- the model -------------------------------------------------------------------------------------------------------

it('says the model is down once after ten minutes, and back with how long', function () {
    $t = at('2026-11-27 03:00');
    [$s, $m] = Health::model([], false, $t);
    expect($m)->toBe([]);
    [$s, $m] = Health::model($s, false, $t + 9 * 60);
    expect($m)->toBe([]);
    [$s, $m] = Health::model($s, false, $t + 10 * 60);
    expect($m)->toHaveCount(1)
        ->and($m[0])->toMatchArray(['kind' => 'condition', 'key' => 'analyst-down', 'level' => 'important',
            'speak' => 'The language model is not answering. Stories and editions will wait.', 'url' => 'http://ww.test/monitor']);
    [$s, $m] = Health::model($s, false, $t + 15 * 60);
    expect($m)->toBe([]);   // raised once
    [$s, $m] = Health::model($s, true, $t + 72 * 60);
    expect(keys($m))->toBe(['clear analyst-down', 'The language model is back after an hour and 12 minutes'])
        ->and($m[1]['speak'])->toBe('The language model is back after an hour and 12 minutes.');
    [$s, $m] = Health::model($s, true, $t + 80 * 60);
    expect($m)->toBe([])
        ->and(Health::overlap($s['model']['spells'], null, $t, $t + 3600))->toBe(60);
});

it('says nothing about a short blip, but counts its minutes', function () {
    $t = at('2026-11-27 03:00');
    [$s] = Health::model([], false, $t);
    [$s, $m] = Health::model($s, true, $t + 5 * 60);
    expect($m)->toBe([])->and(Health::overlap($s['model']['spells'], null, $t - 3600, $t + 3600))->toBe(5);
});

// --- the queue -------------------------------------------------------------------------------------------------------

it('notes the queue behind at an hour, raises it at three, and says when it caught up', function () {
    $t = at('2026-11-27 03:00');
    [$s, $m] = Health::queue([], 59, 1, $t);
    expect($m)->toBe([]);
    [$s, $m] = Health::queue($s, 61, 1, $t);
    expect($m[0])->toMatchArray(['key' => 'queue-behind', 'level' => 'notice', 'title' => 'The queue has been behind for an hour', 'speak' => null]);
    [$s, $m] = Health::queue($s, 120, 1, $t);
    expect($m)->toBe([]);
    [$s, $m] = Health::queue($s, 50, 200, $t);   // the worker silent for 200 minutes
    expect($m[0])->toMatchArray(['key' => 'queue-behind', 'level' => 'important', 'speak' => 'The queue has been behind for 3 hours.']);
    [$s, $m] = Health::queue($s, 50, 1, $t);      // under the clear threshold? not yet (45)
    expect($m)->toBe([]);
    [$s, $m] = Health::queue($s, null, 1, $t);
    expect(keys($m))->toBe(['clear queue-behind', 'The queue has caught up'])->and($m[1]['speak'])->toBe('The queue has caught up.');
});

it('tells failed jobs in one notice at most hourly, leaving out the shows that tell their own', function () {
    $t = at('2026-11-27 03:00');
    [$s, $m] = Health::failed([], [], $t);   // first run: only failures after now count
    [$s, $m] = Health::failed($s, [['WriteStories', $t + 60], ['WriteStories', $t + 120], ['ProduceBroadcast', $t + 130]], $t + 300);
    expect(keys($m))->toBe(['2 jobs failed in the last hour: WriteStories ×2']);
    [$s, $m] = Health::failed($s, [['WriteStories', $t + 120], ['FactCards', $t + 600]], $t + 900);   // one already seen
    expect($m)->toBe([]);   // within the hour: kept
    [$s, $m] = Health::failed($s, [], $t + 3900);
    expect(keys($m))->toBe(['1 job failed in the last hour: FactCards']);
    [$s, $m] = Health::failed($s, [], $t + 7200);
    expect($m)->toBe([]);
});

// --- missed editions -------------------------------------------------------------------------------------------------

it('raises a missed edition 45 minutes after its time, only for slots after the first run', function () {
    $first = at('2026-11-27 05:00');
    [$s, $m] = Health::editions([], editionsIn(), $first);   // the overnight edition (02:00) is before the first run
    expect($m)->toBe([]);
    [$s, $m] = Health::editions($s, editionsIn(), at('2026-11-27 07:14'));
    expect($m)->toBe([]);
    [$s, $m, $late] = Health::editions($s, editionsIn(model: false), at('2026-11-27 07:15'));
    expect($m)->toHaveCount(1)->and($m[0])->toMatchArray(['key' => 'edition-missed:2026-11-27:morning', 'level' => 'important',
        'title' => 'The morning edition did not run', 'speak' => 'The morning edition did not run.', 'url' => 'http://ww.test/shows'])
        ->and($late)->toBe([]);   // the model is not answering: no late edition yet
    [$s, $m] = Health::editions($s, editionsIn(model: false), at('2026-11-27 07:20'));
    expect($m)->toBe([]);   // raised once
});

it('does not say a failed edition twice aloud, nor count one being produced', function () {
    $s = Health::editions([], editionsIn(), at('2026-11-27 06:00'))[0];
    $producing = [['edition' => 'morning', 'date' => '2026-11-27', 'status' => 'producing', 'created' => at('2026-11-27 06:50')]];
    [$s, $m] = Health::editions($s, editionsIn($producing, busy: true), at('2026-11-27 07:30'));
    expect($m)->toBe([]);
    $failed = [['edition' => 'morning', 'date' => '2026-11-27', 'status' => 'failed', 'created' => at('2026-11-27 06:05')]];
    [$s, $m, $late] = Health::editions($s, editionsIn($failed, model: false), at('2026-11-27 07:35'));
    expect($m[0])->toMatchArray(['title' => 'The morning edition failed', 'speak' => null]);
    $stuck = [['edition' => 'midday', 'date' => '2026-11-27', 'status' => 'producing', 'created' => at('2026-11-27 12:35')]];
    expect(Health::outcome(['edition' => 'midday', 'date' => '2026-11-27'], $stuck, at('2026-11-27 14:10')))->toBe('failed');
});

it('produces a missed edition late once, when the model answers again, and clears it when ready', function () {
    $s = Health::editions([], editionsIn(), at('2026-11-27 06:00'))[0];
    [$s, $m, $late] = Health::editions($s, editionsIn(model: false), at('2026-11-27 07:15'));
    expect($late)->toBe([]);
    [$s, $m, $late] = Health::editions($s, editionsIn(model: true, busy: true), at('2026-11-27 07:40'));
    expect($late)->toBe([]);   // never while another edition is being produced
    [$s, $m, $late] = Health::editions($s, editionsIn(model: true), at('2026-11-27 07:45'));
    expect($late)->toBe(['morning'])
        ->and(keys($m))->toBe(['The morning edition is running late: started now'])
        ->and($m[0]['speak'])->toBe('The morning edition is running late: started now.');
    [$s, $m, $late] = Health::editions($s, editionsIn(model: true), at('2026-11-27 08:30'));
    expect($late)->toBe([]);   // never twice for one slot, even if the late one never appeared
    $ready = [['edition' => 'morning', 'date' => '2026-11-27', 'status' => 'ready', 'created' => at('2026-11-27 08:10')]];
    [$s, $m] = Health::editions($s, editionsIn($ready), at('2026-11-27 08:35'));
    expect(keys($m))->toBe(['clear edition-missed:2026-11-27:morning']);
});

it('gives up a late edition after four hours, or when the next one is near, and can be switched off', function () {
    $s = Health::editions([], editionsIn(), at('2026-11-27 06:00'))[0];
    [$s] = Health::editions($s, editionsIn(model: false), at('2026-11-27 07:15'));
    [, , $late] = Health::editions($s, editionsIn(), at('2026-11-27 10:31'));
    expect($late)->toBe([]);   // the morning slot was more than four hours ago
    // the evening slot missed; the model back at 22:30: the next production (overnight, 01:35) is far enough
    $s2 = Health::editions([], editionsIn(), at('2026-11-27 19:00'))[0];
    [$s2] = Health::editions($s2, editionsIn(model: false), at('2026-11-27 20:20'));
    expect(Health::editions($s2, editionsIn(), at('2026-11-27 22:30'))[2])->toBe(['evening']);
    // the overnight slot missed; the model back at 05:20: the morning edition is produced at 06:05, too close
    $s3 = Health::editions([], editionsIn(), at('2026-11-27 01:00'))[0];
    [$s3] = Health::editions($s3, editionsIn(model: false), at('2026-11-27 02:50'));
    expect(Health::editions($s3, editionsIn(), at('2026-11-27 05:20'))[2])->toBe([])
        ->and(Health::editions($s3, editionsIn(), at('2026-11-27 04:00'))[2])->toBe(['overnight']);
    config(['engine.health.catch_up' => false]);
    expect(Health::editions($s3, editionsIn(), at('2026-11-27 04:00'))[2])->toBe([]);
});

it('catches up only the latest of two missed slots', function () {
    $s = Health::editions([], editionsIn(), at('2026-11-27 12:00'))[0];
    [$s, $m] = Health::editions($s, editionsIn(model: false), at('2026-11-27 20:20'));
    expect(keys($m))->toBe(['edition-missed:2026-11-27:midday', 'edition-missed:2026-11-27:evening']);
    [$s, , $late] = Health::editions($s, editionsIn(), at('2026-11-27 21:00'));
    expect($late)->toBe(['evening']);
    expect(Health::editions($s, editionsIn(), at('2026-11-27 21:05'))[2])->toBe([]);
});

it('says nothing about slots while the system was off', function () {
    $s = Health::editions([], editionsIn(), at('2026-11-27 04:00'))[0];
    [$s] = Health::editions($s, editionsIn(on: false), at('2026-11-27 06:00'));
    [$s, $m] = Health::editions($s, editionsIn(model: false), at('2026-11-27 07:20'));
    expect($m)->toBe([]);
});

// --- feeds -----------------------------------------------------------------------------------------------------------

function src(string $key, int $failures, ?int $lastSuccess, int $polled, ?int $created = null): array
{
    return ['key' => $key, 'name' => strtoupper($key), 'failures' => $failures, 'last_success' => $lastSuccess,
        'created' => $created ?? $polled - 30 * 86400, 'polled' => $polled];
}

it('tells one feed failing for a day once, weekly while it lasts, and clears it silently', function () {
    $t = at('2026-11-27 12:00');
    $okAt = fn (int $at) => array_map(fn ($i) => src("ok{$i}", 0, $at, $at), range(1, 20));   // healthy: polled at each check
    $ok = $okAt($t);
    [$s, $m] = Health::feeds([], $ok, $t);   // first run, nothing failing
    expect($m)->toBe([]);
    [$s, $m] = Health::feeds($s, [...$ok, src('arrl', 40, $t - 23 * 3600, $t)], $t);
    expect($m)->toBe([]);
    [$s, $m] = Health::feeds($s, [...$okAt($t + 300), src('arrl', 45, $t - 25 * 3600, $t)], $t + 300);
    expect($m)->toHaveCount(1)->and($m[0])->toMatchArray(['key' => 'feed-down:arrl', 'level' => 'notice', 'title' => 'ARRL has failed for a day',
        'url' => 'http://ww.test/status'])->and($m[0])->not->toHaveKey('speak');
    [$s, $m] = Health::feeds($s, [...$okAt($t + 3 * 86400), src('arrl', 50, $t - 25 * 3600, $t)], $t + 3 * 86400);
    expect($m)->toBe([]);
    [$s, $m] = Health::feeds($s, [...$okAt($t + 7 * 86400 + 300), src('arrl', 99, $t - 25 * 3600, $t)], $t + 7 * 86400 + 300);
    expect(keys($m))->toBe(['ARRL is still failing']);
    [$s, $m] = Health::feeds($s, [...$okAt($t + 8 * 86400), src('arrl', 0, $t + 8 * 86400, $t + 8 * 86400)], $t + 8 * 86400);
    expect(keys($m))->toBe(['clear feed-down:arrl']);
});

it('sums up feeds already failing on the first run instead of one notice each', function () {
    $t = at('2026-11-27 12:00');
    [$s, $m] = Health::feeds([], [src('a', 40, $t - 2 * 86400, $t), src('b', 30, null, $t), src('c', 0, $t, $t)], $t);
    expect(keys($m))->toBe(['feed-down:a', 'feed-down:b', '2 feeds have failed for a day or more'])
        ->and($m[0]['level'])->toBe('ambient')->and($m[2]['text'])->toBe('A, B');
});

it('raises many feeds failing on two checks in a row, and says when they work again', function () {
    $t = at('2026-11-27 12:00');
    $mk = fn (int $bad, int $good, int $now) => [...array_map(fn ($i) => src("bad{$i}", 1, $now - 600, $now), range(1, $bad)),
        ...array_map(fn ($i) => src("ok{$i}", 0, $now, $now), range(1, $good))];
    [$s, $m] = Health::feeds([], $mk(7, 3, $t), $t);   // 70%, but fewer than 8
    expect($m)->toBe([]);
    [$s, $m] = Health::feeds($s, $mk(10, 20, $t), $t);  // 33%, 10: first hit
    expect($m)->toBe([]);
    [$s, $m] = Health::feeds($s, $mk(10, 20, $t + 300), $t + 300);
    expect($m[0])->toMatchArray(['key' => 'feeds-failing', 'level' => 'important',
        'speak' => 'Many feeds are failing at once. It is probably the network or DNS, not the sources.']);
    [$s, $m] = Health::feeds($s, $mk(5, 25, $t + 600), $t + 600);   // 17%: not cleared yet (hysteresis)
    expect($m)->toBe([]);
    [$s, $m] = Health::feeds($s, $mk(2, 28, $t + 900), $t + 900);
    expect(keys($m))->toBe(['clear feeds-failing', 'The feeds are working again']);
});

it('finds a category quiet for much longer than its own longest gap', function () {
    $t = at('2026-11-27 12:00');
    $busy = range($t - 7 * 86400, $t - 600, 1800);   // every half hour, the last 10 minutes ago
    $stopped = range($t - 7 * 86400, $t - 8 * 3600, 1800);   // every half hour until 8 hours ago
    $sparse = range($t - 7 * 86400, $t - 8 * 3600, 6 * 3600);   // every 6 hours: 8 hours is not unusual
    $few = range($t - 7 * 86400, $t - 2 * 86400, 86400);
    $q = Health::quietCategories(['news' => $busy, 'cyber' => $stopped, 'official' => $sparse, 'tiny' => $few], $t);
    expect(array_keys($q))->toBe(['cyber'])->and($q['cyber'])->toBe([480, 30]);
    [$s, $m] = Health::quiet([], $q, []);
    expect($m[0])->toMatchArray(['key' => 'category-quiet:cyber', 'level' => 'ambient']);   // the first run: beads only
    [$s, $m] = Health::quiet(['quiet' => []], $q, []);
    expect($m[0])->toMatchArray(['level' => 'notice', 'title' => 'No new Cyber headlines for 8 hours']);
    [$s, $m] = Health::quiet($s, [], []);
    expect(keys($m))->toBe(['clear category-quiet:cyber']);
});

// --- the voice studio ------------------------------------------------------------------------------------------------

it('raises the voice studio after two failed probes, unspoken, and notes it back', function () {
    $t = at('2026-11-27 12:00');
    [$s, $m] = Health::voice([], false, $t);
    expect($m)->toBe([]);
    [$s, $m] = Health::voice($s, false, $t + 300);
    expect($m[0])->toMatchArray(['key' => 'voice-down', 'level' => 'important', 'text' => 'Broadcasts cannot be voiced until it is back.'])
        ->and($m[0])->not->toHaveKey('speak');
    [$s, $m] = Health::voice($s, false, $t + 600);
    expect($m)->toBe([]);
    [$s, $m] = Health::voice($s, true, $t + 1800);
    expect(keys($m))->toBe(['clear voice-down', 'The voice studio is back'])
        ->and(Health::overlap($s['voice']['spells'], null, $t - 60, $t + 3600))->toBe(30);
    [$s, $m] = Health::voice($s, false, $t + 2000);
    [$s, $m] = Health::voice($s, true, $t + 2300);
    expect($m)->toBe([]);   // one failed probe, never raised: nothing to clear
});

// --- warnings at Here ------------------------------------------------------------------------------------------------

function warn(string $id, int $level, string $event = 'heavy rain warning', bool $spoken = false): array
{
    return ['id' => $id, 'level' => $level, 'place' => 'Millbrook', 'here' => true, 'text' => ucfirst($event).' is out for Millbrook.',
        'end' => "The {$event} for Millbrook has ended", 'detail' => null, 'url' => 'http://ww.test/locations/1',
        'tropical' => Health::tropical($event), 'spoken' => $spoken];
}

it('learns the warnings already out on the first run, then says new ones once and notes their end quietly', function () {
    $t = at('2026-11-27 12:00');
    [$s, $m] = Health::warnings([], ['1:heat' => warn('old', 2, 'heat warning')], $t);
    expect($m)->toBe([]);
    $now = ['1:heat' => warn('old', 2, 'heat warning'), '1:rain' => warn('urn:x', 2)];
    [$s, $m] = Health::warnings($s, $now, $t + 300);
    expect($m)->toHaveCount(1)->and($m[0])->toMatchArray(['kind' => 'condition', 'key' => 'warning:'.substr(sha1('urn:x'), 0, 12),
        'level' => 'important', 'speak' => 'Heavy rain warning is out for Millbrook.', 'url' => 'http://ww.test/locations/1']);
    [$s, $m] = Health::warnings($s, $now, $t + 600);
    expect($m)->toBe([]);
    [$s, $m] = Health::warnings($s, ['1:rain' => warn('urn:x', 2)], $t + 900);
    expect(keys($m))->toBe(['clear warning:'.substr(sha1('old'), 0, 12), 'The heat warning for Millbrook has ended'])
        ->and($m[1])->not->toHaveKey('speak')->and($m[1]['level'])->toBe('notice');
});

it('makes a tropical storm critical, and leaves what Escalate already says aloud to it', function () {
    $t = at('2026-11-27 12:00');
    $s = Health::warnings([], [], $t)[0];
    [$s, $m] = Health::warnings($s, ['1:ts' => warn('ts1', 2, 'tropical storm watch')], $t + 300);
    expect($m[0])->toMatchArray(['level' => 'critical', 'speak' => 'Tropical storm watch is out for Millbrook.']);
    [$s, $m] = Health::warnings($s, ['1:ts' => warn('ts1', 2, 'tropical storm watch'), '1:wind' => warn('w1', 3, 'wind warning', spoken: true)], $t + 600);
    expect($m[0])->toMatchArray(['level' => 'ambient', 'speak' => null]);
    // upgraded: said again under the same key
    [$s, $m] = Health::warnings($s, ['1:ts' => warn('ts2', 3, 'tropical storm watch'), '1:wind' => warn('w1', 3, 'wind warning', spoken: true)], $t + 900);
    expect($m[0]['key'])->toBe('warning:'.substr(sha1('ts1'), 0, 12));
    expect(Health::tropical('Aviso de ciclón tropical'))->toBeTrue()->and(Health::tropical('Hurricane Warning'))->toBeTrue()
        ->and(Health::tropical('Heavy rain warning'))->toBeFalse();
});

it('words durations', function () {
    expect(Health::minutes(1))->toBe('a minute')->and(Health::minutes(12))->toBe('12 minutes')->and(Health::minutes(60))->toBe('an hour')
        ->and(Health::minutes(125))->toBe('2 hours and 5 minutes');
});

it('says so when no feed at all has been fetched for half an hour, and when they are fetched again', function () {
    $t = at('2026-12-03 12:00');
    $stale = array_map(fn ($i) => src("s{$i}", 0, $t - 20 * 3600, $t - 20 * 3600), range(1, 20));   // 0 failures of 0 polled
    [$s, $m] = Health::feeds([], $stale, $t);
    expect(keys($m))->not->toContain('feeds-stalled');
    [$s, $m] = Health::feeds($s, $stale, $t + 300);
    expect($m[0] ?? null)->toMatchArray(['key' => 'feeds-stalled', 'level' => 'important'])->and($m[0])->toHaveKey('speak');
    [$s, $m] = Health::feeds($s, $stale, $t + 600);
    expect(keys($m))->not->toContain('feeds-stalled');   // said once
    $fresh = array_map(fn ($i) => src("s{$i}", 0, $t + 900, $t + 900), range(1, 20));
    [$s, $m] = Health::feeds($s, $fresh, $t + 900);
    expect(keys($m))->toContain('clear feeds-stalled')->toContain('The feeds are being fetched again');
});

it('says nothing about stalled feeds while the system is switched off', function () {
    $t = at('2026-12-03 12:00');
    $stale = array_map(fn ($i) => src("s{$i}", 0, $t - 20 * 3600, $t - 20 * 3600), range(1, 20));
    [$s, $m] = Health::feeds([], $stale, $t, false);
    [$s, $m] = Health::feeds($s, $stale, $t + 300, false);
    expect($m)->toBe([]);
});

it('names the model and keys its notice from the pack, and picks up the state it kept under its old name', function () {
    config(['newsroom.notify.analyst_name' => 'Qwen', 'newsroom.notify.analyst_key' => 'gwen']);
    $t = at('2026-11-27 03:00');
    [$s, $m] = Health::model(['gwen' => ['down_since' => $t - 600, 'raised' => false, 'spells' => []]], false, $t);
    expect($m[0])->toMatchArray(['key' => 'gwen-down', 'title' => 'Qwen is not answering'])
        ->and($s)->toHaveKey('model')->not->toHaveKey('gwen');
});
