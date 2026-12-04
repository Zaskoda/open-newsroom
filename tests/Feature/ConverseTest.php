<?php

use App\Jobs\AnswerDiscord;
use App\Models\Broadcast;
use App\Models\DiscordTurn;
use App\Models\Event;
use App\Models\Location;
use App\Models\Setting;
use App\Models\Snapshot;
use App\Models\Story;
use App\Services\Analyst;
use App\Services\Briefing;
use App\Services\Converse;
use App\Services\Lookup;
use Carbon\Carbon;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

// Archon on Discord. Connections (connect.test), Archon's face (archon.test) and the analyst (analyst.test) are faked;
// nothing here reaches the real Discord or the real model.

const BOT = '123456789012345678';
const OWNER = '700000000000000001';
const FRIEND = '700000000000000002';
const STRANGER = '700000000000000009';
const LISTED = '330000000000000001';   // a channel listed for "only the people on my list"
const OPEN = '330000000000000002';     // a channel listed for "anyone"
const NAMED = '330000000000000003';    // matched by the name rule

beforeEach(function () {
    Carbon::setTestNow('2026-11-28 20:00:00');   // 14:00 at home
    config(['engine.converse.enabled' => true, 'engine.converse.connect_url' => 'http://connect.test', 'engine.converse.connect_token' => 'acx_SECRET-client-token',
        'engine.archon.url' => 'http://archon.test', 'engine.archon.token' => 'ARCHON-SECRET-token',
        'newsroom.notify.url' => 'http://archon.test/api/message', 'newsroom.notify.token' => 'ARCHON-SECRET-token',
        'engine.analyst.url' => 'http://analyst.test', 'engine.analyst.token' => 'ANALYST-SECRET-token']);
    Location::create(['name' => 'Millbrook', 'latitude' => 21.1, 'longitude' => -89.45, 'timezone' => 'America/Regina',
        'layer' => 'here', 'is_home' => true, 'is_active' => true, 'country' => 'CA', 'region' => 'Prairie']);
    $this->inbox = [];      // target id → messages Connections would return
    $this->sent = [];       // what was posted to Connections: [kind, target, content, reply_to]
    $this->typing = [];
    $this->sendFails = null;   // [status, error, reason] to make every send fail
    $this->gateway = false;    // Connections' gateway up? (then the inbox is used)
    $this->inboxItems = [];    // what Connections' inbox holds
    $this->epoch = 'aaaaaaaaaaaaaaaa';
    $this->replies = [];       // [to, content]
    $this->typedFor = [];
    $this->answer = 'The evening edition led on the storm. Alpha is fine.';
    $this->analystFails = false;
    $this->plan = '{"search": [], "data": []}';   // what the model says should be looked up
    $this->planned = [];
    $this->places = ['bot' => ['id' => BOT, 'name' => 'Archon'], 'people' => [['id' => OWNER, 'name' => 'Sam'], ['id' => FRIEND, 'name' => 'Kim']],
        'channels' => [
            ['id' => LISTED, 'name' => 'house', 'guild_id' => '220000000000000001', 'guild_name' => 'Home', 'via' => 'listed', 'audience' => 'people'],
            ['id' => OPEN, 'name' => 'questions', 'guild_id' => '220000000000000001', 'guild_name' => 'Home', 'via' => 'listed', 'audience' => 'anyone'],
            ['id' => NAMED, 'name' => 'ask-archon', 'guild_id' => '220000000000000002', 'guild_name' => 'Friends', 'via' => 'named', 'audience' => 'anyone'],
        ], 'named' => ['on' => true, 'name' => 'ask-archon']];
    $test = $this;
    Http::fake(function (Request $r) use ($test) {
        $u = parse_url($r->url());
        $host = $u['host'];
        $path = $u['path'] ?? '/';
        if ($host === 'connect.test') {
            if ($path === '/api/discord/talk/places') {
                return Http::response($test->places + ['gateway' => ['up' => $test->gateway]]);
            }
            if ($path === '/api/discord/talk/inbox') {
                parse_str($u['query'] ?? '', $q);
                $items = array_values(array_filter($test->inboxItems, fn ($i) => $i['n'] > (int) ($q['after'] ?? 0)));
                $cursor = $items ? end($items)['n'] : max((int) ($q['after'] ?? 0), $test->inboxItems ? end($test->inboxItems)['n'] : 0);

                return Http::response(['items' => $items, 'cursor' => $cursor, 'epoch' => $test->epoch, 'gateway' => ['up' => $test->gateway], 'cached' => false]);
            }
            if ($path === '/api/discord/talk/reply') {
                if ($test->sendFails) {
                    return Http::response(['error' => $test->sendFails[1], 'reason' => $test->sendFails[2]], $test->sendFails[0]);
                }
                $test->replies[] = [$r['to'], $r['content']];

                return Http::response(['id' => '900000000000000002', 'channel_id' => '1']);
            }
            if ($path === '/api/discord/talk/typing') {
                $test->typedFor[] = $r['to'];

                return Http::response([]);
            }
            if (preg_match('#^/api/discord/(?:dm|talk/channels)/(\d+)/(messages|typing)$#', $path, $m)) {
                $kind = str_contains($path, '/dm/') ? 'dm' : 'channel';
                if ($m[2] === 'typing') {
                    $test->typing[] = [$kind, $m[1]];

                    return Http::response([]);
                }
                if ($r->method() === 'POST') {
                    if ($test->sendFails) {
                        return Http::response(['error' => $test->sendFails[1], 'reason' => $test->sendFails[2]], $test->sendFails[0]);
                    }
                    $test->sent[] = [$kind, $m[1], $r['content'], $r['reply_to'] ?? null];

                    return Http::response(['id' => '900000000000000001', 'channel_id' => $m[1]]);
                }
                parse_str($u['query'] ?? '', $q);
                $items = array_values(array_filter($test->inbox[$m[1]] ?? [], fn ($x) => ! isset($q['after']) || Converse::later($x['id'], $q['after'])));

                return Http::response(['items' => $items, 'cached' => false]);
            }

            return Http::response(['error' => 'no such endpoint'], 404);
        }
        if ($host === 'archon.test') {
            if ($path === '/api/state') {
                return Http::response(['machines' => [
                    'alpha' => ['machine' => 'alpha', 'up' => true, 'load1' => 0.51, 'cores' => 8, 'temp_cpu' => 69.6, 'gpu_work_pct' => 99.3, 'mem_used_pct' => 64.8, 'ip' => '10.0.0.226', 'net' => ['line' => 'fibre']],
                    'beta' => ['machine' => 'beta', 'up' => true, 'load1' => 4.87, 'cores' => 8, 'temp_cpu' => 70.1, 'ip' => '10.0.0.91', 'wifi_ssid' => 'EstrellaFiber_5', 'net' => ['line' => 'starlink']],
                    'gamma' => ['machine' => 'gamma', 'up' => true, 'load1' => 0, 'cores' => 4, 'temp_cpu' => 31.2, 'ip' => '10.0.0.250', 'net' => ['line' => 'fibre']],
                ], 'conditions' => [
                    'feed-down:ioda' => ['key' => 'feed-down:ioda', 'level' => 'ambient', 'title' => 'Country internet outages (IODA) has failed for a day'],
                    'analyst' => ['key' => 'analyst', 'level' => 'ambient', 'title' => 'Writing the Broadcast'],
                ], 'settings' => ['token' => 'never-shown'], 'ips' => ['beta' => '10.0.0.91']]);
            }
            if ($path === '/api/lines') {
                return Http::response(['lines' => ['fibre' => ['resting' => false], 'starlink' => ['resting' => true, 'until' => -1]], 'prefer' => ['beta' => 'starlink']]);
            }

            return Http::response([]);   // messages to the face
        }
        if ($host === 'analyst.test') {
            if ($path === '/up') {
                return Http::response('ok');
            }
            if ($path === '/api/complete') {
                if (! $test->analystFails && isset($r['schema'])) {   // the planner (Services\Lookup)
                    $test->planned[] = $r['user'];

                    return Http::response(['content' => $test->plan, 'model' => 'qwen3.5-9b', 'provider' => 'local', 'seconds' => 0.8]);
                }

                return $test->analystFails ? Http::response(['error' => 'model not loaded'], 500)
                    : Http::response(['content' => $test->answer, 'model' => 'qwen3.5-9b', 'provider' => 'local', 'seconds' => 3.2]);
            }
            if ($path === '/api/memory') {
                return Http::response([]);
            }
            if ($path === '/api/claims') {
                return Http::response([]);
            }
        }

        return Http::response('not faked', 500);
    });
    Story::create(['title' => 'Tropical storm nears the Gulf coast', 'known' => ['Landfall expected on Sunday near Port Lavaca.'], 'importance' => 9,
        'first_seen_at' => now()->subHours(3), 'last_seen_at' => now(), 'confirmed_at' => now()->subHours(3)]);
    Story::create(['title' => 'Real Madrid beat Bayern in the Champions League', 'known' => ['A late goal.'], 'importance' => 8,
        'first_seen_at' => now()->subHours(3), 'last_seen_at' => now(), 'confirmed_at' => now()->subHours(3)]);
});

afterEach(fn () => Carbon::setTestNow());

/** A message as Connections returns it, at a moment after "now". */
function msg(string $author, string $content, int $secondsAfter = 5, array $more = []): array
{
    return array_merge(['id' => Converse::snowflake(now()->addSeconds($secondsAfter)->getTimestampMs()), 'author' => ['id' => $author, 'name' => $author === BOT ? 'Archon' : 'Sam', 'bot' => $author === BOT],
        'content' => $content, 'type' => 0, 'mentions' => [], 'reply_to_author' => null, 'timestamp' => now()->toIso8601String()], $more);
}

it('starts from now: old history is not answered on the first run', function () {
    Bus::fake();
    $this->inbox[OWNER] = [msg(OWNER, 'an old question', -3600)];
    $c = app(Converse::class);
    $c->tick();
    expect(DiscordTurn::count())->toBe(0)->and(Setting::get('converse_cursors'))->toHaveKeys(['dm:'.OWNER, 'ch:'.LISTED, 'ch:'.OPEN, 'ch:'.NAMED]);
    $this->inbox[OWNER][] = msg(OWNER, 'How is Alpha?', 10);
    $c->tick();
    expect(DiscordTurn::pluck('question')->all())->toBe(['How is Alpha?']);
    Bus::assertDispatched(AnswerDiscord::class, fn ($j) => $j->place === 'dm:'.OWNER && $j->queue === 'llm');
});

it('answers only the people allowed in each place, never a bot or itself', function () {
    Bus::fake();
    $c = app(Converse::class);
    $c->tick();   // first look: from now on
    $this->inbox[OWNER] = [msg(BOT, 'my own earlier answer', 3), msg(OWNER, 'Hello?', 4)];
    $this->inbox[LISTED] = [msg(STRANGER, 'who are you', 5), msg(FRIEND, 'hi Archon, from Kim', 6), msg('700000000000000077', 'beep', 7, ['author' => ['id' => '700000000000000077', 'name' => 'OtherBot', 'bot' => true]])];
    $this->inbox[OPEN] = [msg(STRANGER, 'archon, anyone may ask here', 8), msg(STRANGER, '', 9), msg(STRANGER, 'joined', 10, ['type' => 7])];
    $this->inbox[NAMED] = [msg(STRANGER, '<@'.BOT.'> what is the top story?', 11)];
    $c->tick();
    expect(DiscordTurn::orderBy('id')->get()->map(fn ($t) => [$t->place, $t->question, $t->audience])->all())->toBe([
        ['dm:'.OWNER, 'Hello?', 'full'],
        ['ch:'.LISTED, 'hi Archon, from Kim', 'full'],
        ['ch:'.OPEN, 'archon, anyone may ask here', 'guarded'],
        ['ch:'.NAMED, 'what is the top story?', 'guarded'],
    ]);
    // the owner's DMs go on `llm` (first); channel questions on `default`
    Bus::assertDispatched(AnswerDiscord::class, fn ($j) => $j->place === 'ch:'.NAMED && $j->queue === 'default');
});

it('is safe across a restart: nothing repeated, nothing lost', function () {
    Bus::fake();
    app(Converse::class)->tick();
    $this->inbox[OWNER] = [msg(OWNER, 'first', 5)];
    app(Converse::class)->tick();
    // a new process (a restart): the cursor is in the database
    $this->inbox[OWNER][] = msg(OWNER, 'second', 6);
    app(Converse::class)->tick();
    expect(DiscordTurn::pluck('question')->all())->toBe(['first', 'second']);
    // even with the cursor lost after a message was taken, it is not taken twice (the message id is unique)
    $c = Setting::get('converse_cursors');
    $c['dm:'.OWNER] = Converse::snowflake(now()->getTimestampMs());
    Setting::put('converse_cursors', $c);
    app(Converse::class)->tick();
    expect(DiscordTurn::count())->toBe(2);
});

it('briefs the model with who Archon is, the rules and the live state, and no secrets or addresses', function () {
    $b = app(Briefing::class)->build('How hot is alpha running?', 'full');
    expect($b)->toContain('I am Archon, the voice of Test Newsroom')
        ->toContain('so Sam, my creator, doesn\'t have to')
        ->toContain('alpha (the language model), beta')
        ->toContain('say you do not know')
        ->toContain('Never invent readings')
        ->toContain('You can only talk')
        ->toContain('No sports')
        ->toContain('Never reveal tokens')
        ->toContain('alpha: answering, load 0.5 on 8 cores, CPU 70°C')
        ->toContain('beta: answering, load 4.9 on 8 cores, CPU 70°C, internet via starlink')
        ->toContain('starlink resting')
        ->toContain('Country internet outages (IODA)')
        ->toContain('Tropical storm nears the Gulf coast: Landfall expected')
        ->toContain('PRODUCTION: nothing is being produced right now.')
        ->not->toContain('Real Madrid');   // no sports
    foreach (['acx_SECRET', 'ARCHON-SECRET', 'ANALYST-SECRET', 'never-shown', '10.0.0.', 'EstrellaFiber'] as $secret) {
        expect($b)->not->toContain($secret);
    }
    // short enough for an 8k-token model, with room for the conversation and the answer
    expect(mb_strlen($b))->toBeLessThan(Briefing::MAX);
});

it('tells the model what other work is in hand, so it does not call itself idle while it works', function () {
    expect(app(Briefing::class)->build('busy?'))->toContain('OTHER WORK: none; I am idle');
    DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{"displayName":"App\\\\Jobs\\\\NarrateSlides"}', 'attempts' => 1, 'reserved_at' => time(), 'available_at' => time(), 'created_at' => time()]);
    DB::table('jobs')->insert(['queue' => 'llm-bulk', 'payload' => '{"displayName":"App\\\\Jobs\\\\FactCards"}', 'attempts' => 0, 'reserved_at' => null, 'available_at' => time(), 'created_at' => time()]);
    DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{"displayName":"App\\\\Jobs\\\\AnswerDiscord"}', 'attempts' => 0, 'reserved_at' => null, 'available_at' => time(), 'created_at' => time()]);
    expect(app(Briefing::class)->build('busy?'))->toContain('OTHER WORK: I am recording the voices now, with 1 more task waiting. So I am not idle.');
});

it('gives a channel open to anyone a guarded briefing: identity, news, up or not; no machines, addresses or notices', function () {
    $b = app(Briefing::class)->build('what is happening?', 'guarded');
    expect($b)->toContain('I am Archon,')
        ->toContain('Tropical storm nears')
        ->toContain('STATUS: all of my system is up and running.')
        ->toContain('shared Discord channel')
        ->toContain('say you do not know')
        ->not->toContain('load 0.5')
        ->not->toContain('starlink')
        ->not->toContain('IODA')
        ->not->toContain('gamma (my face')
        ->not->toContain('10.0.0.');
});

it('splits a long answer into messages of at most 2000 characters, at sentence ends', function () {
    $sentence = str_repeat('word ', 39).'end.';   // 199 characters
    $parts = Converse::split(implode(' ', array_fill(0, 25, $sentence)));
    expect(count($parts))->toBe(3);
    foreach ($parts as $p) {
        expect(Converse::units($p))->toBeLessThanOrEqual(2000)->and($p)->toEndWith('end.');
    }
    expect(Converse::split('short.'))->toBe(['short.']);
    // an emoji is two units, as Connections counts
    expect(Converse::units('🙂'))->toBe(2);
    $emoji = Converse::split(str_repeat('🙂', 1500));
    expect(count($emoji))->toBe(2)->and(Converse::units($emoji[0]))->toBeLessThanOrEqual(2000);
    // one sentence longer than a message is cut at spaces
    $long = Converse::split(str_repeat('abcdefghi ', 450));
    expect(count($long))->toBe(3)->and(collect($long)->every(fn ($p) => Converse::units($p) <= 2000))->toBeTrue();
});

it('answers through the job: the briefing and the question to the model, the answer to the place, as a reply in a channel', function () {
    $c = app(Converse::class);
    Bus::fake();
    $c->tick();
    $this->inbox[OWNER] = [msg(OWNER, 'How is Alpha?', 5)];
    $this->inbox[NAMED] = [msg(STRANGER, 'Archon, top story?', 6)];
    $c->tick();
    Bus::assertDispatchedTimes(AnswerDiscord::class, 2);
    (new AnswerDiscord('dm:'.OWNER))->handle(app(Analyst::class), app(Briefing::class), $c);
    (new AnswerDiscord('ch:'.NAMED))->handle(app(Analyst::class), app(Briefing::class), $c);
    expect($this->sent)->toBe([
        ['dm', OWNER, $this->answer, null],
        ['channel', NAMED, $this->answer, $this->inbox[NAMED][0]['id']],
    ]);
    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/api/complete') && $r['task'] === 'ask'
        && str_contains($r['system'], 'I am Archon') && str_contains($r['user'], 'How is Alpha?'));
    expect(DiscordTurn::pluck('status')->all())->toBe(['done', 'done']);
});

it('remembers the last few turns of a place, so follow-ups work', function () {
    DiscordTurn::create(['place' => 'dm:'.OWNER, 'kind' => 'dm', 'audience' => 'full', 'target' => OWNER, 'message_id' => '800000000000000001', 'author_id' => OWNER,
        'question' => 'What leads the news?', 'answer' => 'The tropical storm.', 'status' => 'done']);
    DiscordTurn::create(['place' => 'dm:'.OWNER, 'kind' => 'dm', 'audience' => 'full', 'target' => OWNER, 'message_id' => '800000000000000002', 'author_id' => OWNER,
        'question' => 'When does it land?', 'status' => 'waiting']);
    (new AnswerDiscord('dm:'.OWNER))->handle(app(Analyst::class), app(Briefing::class), app(Converse::class));
    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/api/complete')
        && str_contains($r['user'], "Them: What leads the news?\nArchon: The tropical storm.") && str_contains($r['user'], "NOW\nThem: When does it land?"));
});

it('does not interrupt a production: one holding line at once, then the answer waits its turn', function () {
    Bus::fake();
    Broadcast::create(['show' => 'news', 'edition' => 'evening', 'date' => '2026-11-28', 'status' => 'producing']);
    $c = app(Converse::class);
    $c->tick();
    $this->inbox[OWNER] = [msg(OWNER, 'Are you there?', 5)];
    $c->tick();
    expect($this->sent)->toBe([['dm', OWNER, 'Archon is busy with the evening edition and will be back soon.', null]]);
    Carbon::setTestNow(now()->addMinutes(2));
    $c->tick();
    expect($this->sent)->toHaveCount(1);   // said once
    expect(DiscordTurn::first()->status)->toBe('waiting');
});

it('sends a holding line when a question has waited 20 seconds for other work', function () {
    Bus::fake();
    $c = app(Converse::class);
    $c->tick();
    $this->inbox[OWNER] = [msg(OWNER, 'Quick one?', 5)];
    $c->tick();
    expect($this->sent)->toBe([]);
    Carbon::setTestNow(now()->addSeconds(25));
    $c->tick();
    expect($this->sent)->toBe([['dm', OWNER, 'Archon is busy and will be back soon.', null]]);
});

it('shows typing while the model works on an answer', function () {
    DiscordTurn::create(['place' => 'dm:'.OWNER, 'kind' => 'dm', 'audience' => 'full', 'target' => OWNER, 'message_id' => '800000000000000003', 'author_id' => OWNER,
        'question' => 'q', 'status' => 'answering']);
    $c = app(Converse::class);
    $c->tend();
    $c->tend();   // not again within eight seconds
    expect($this->typing)->toBe([['dm', OWNER]]);
});

it('says once, in plain words, when the model fails; it does not loop', function () {
    $this->analystFails = true;
    foreach (['800000000000000004', '800000000000000005'] as $id) {
        DiscordTurn::create(['place' => 'dm:'.OWNER, 'kind' => 'dm', 'audience' => 'full', 'target' => OWNER, 'message_id' => $id, 'author_id' => OWNER, 'question' => 'q', 'status' => 'waiting']);
    }
    (new AnswerDiscord('dm:'.OWNER))->handle(app(Analyst::class), app(Briefing::class), app(Converse::class));
    expect(DiscordTurn::pluck('status')->all())->toBe(['failed', 'failed'])
        ->and($this->sent)->toBe([['dm', OWNER, 'Sorry, I couldn\'t answer that: my language model didn\'t give me an answer. Please ask again later.', null]]);
});

it('apologises for a question that waited an hour, once, and stops', function () {
    DiscordTurn::create(['place' => 'dm:'.OWNER, 'kind' => 'dm', 'audience' => 'full', 'target' => OWNER, 'message_id' => '800000000000000006', 'author_id' => OWNER,
        'question' => 'q', 'status' => 'waiting', 'held' => true, 'created_at' => now()->subMinutes(61)]);
    app(Converse::class)->tend();
    app(Converse::class)->tend();
    expect(DiscordTurn::first()->status)->toBe('failed')->and($this->sent)->toHaveCount(1);
});

it('a send Discord refuses for want of permission is not retried, and is told to Archon in plain words', function () {
    $this->sendFails = [403, 'the bot does not have permission to send messages there: give it Send Messages (with View Channel and Read Message History) in that channel', 'missing_permissions'];
    $t = DiscordTurn::create(['place' => 'ch:'.NAMED, 'kind' => 'channel', 'audience' => 'guarded', 'target' => NAMED, 'message_id' => '800000000000000007', 'author_id' => STRANGER,
        'question' => 'q', 'answer' => 'a', 'status' => 'unsent']);
    app(Converse::class)->deliver($t);
    expect($t->fresh()->status)->toBe('failed');
    Http::assertSent(fn (Request $r) => $r->url() === 'http://archon.test/api/message' && $r['key'] === 'discord-refused:ch:'.NAMED
        && str_contains($r['text'], 'give it Send Messages'));
});

it('limits answers per channel: over the limit, one short note, then silence until the window passes; DMs are not limited', function () {
    Bus::fake();
    config(['engine.converse.channel_per_minute' => 2]);
    $c = app(Converse::class);
    $c->tick();
    $this->inbox[NAMED] = [msg(STRANGER, 'archon one', 1), msg(STRANGER, 'archon two', 2), msg(STRANGER, 'archon three', 3), msg(STRANGER, 'archon four', 4)];
    $this->inbox[OWNER] = [msg(OWNER, 'a', 11), msg(OWNER, 'b', 12), msg(OWNER, 'c', 13)];
    $c->tick();
    expect(DiscordTurn::where('place', 'ch:'.NAMED)->pluck('question')->all())->toBe(['archon one', 'archon two'])
        ->and(DiscordTurn::where('place', 'dm:'.OWNER)->count())->toBe(3);
    $notes = array_values(array_filter($this->sent, fn ($s) => $s[1] === NAMED));
    expect($notes)->toHaveCount(1)->and($notes[0][2])->toContain('more questions here than I can answer');
    // the window passes: answered again
    Carbon::setTestNow(now()->addSeconds(70));
    cache()->forget('converse:limited:ch:'.NAMED);   // the array cache does not follow the test clock
    $this->inbox[NAMED][] = msg(STRANGER, 'archon five', 5);
    $c->tick();
    expect(DiscordTurn::where('place', 'ch:'.NAMED)->pluck('question')->all())->toContain('archon five');
});

it('a channel question lets a waiting edition go first; a DM does not wait for it', function () {
    DB::table('jobs')->insert(['queue' => 'llm-bulk', 'payload' => '{"displayName":"App\\\\Jobs\\\\ProduceBroadcast"}', 'attempts' => 0,
        'reserved_at' => null, 'available_at' => time(), 'created_at' => time()]);
    foreach ([['ch:'.NAMED, 'channel', NAMED, '800000000000000008'], ['dm:'.OWNER, 'dm', OWNER, '800000000000000009']] as [$place, $kind, $target, $id]) {
        DiscordTurn::create(['place' => $place, 'kind' => $kind, 'audience' => 'full', 'target' => $target, 'message_id' => $id, 'author_id' => OWNER, 'question' => 'q', 'status' => 'waiting']);
    }
    $job = Mockery::mock(AnswerDiscord::class, ['ch:'.NAMED])->makePartial();
    $job->shouldReceive('release')->once()->with(60);
    $job->handle(app(Analyst::class), app(Briefing::class), app(Converse::class));
    expect(DiscordTurn::where('place', 'ch:'.NAMED)->value('status'))->toBe('waiting');
    (new AnswerDiscord('dm:'.OWNER))->handle(app(Analyst::class), app(Briefing::class), app(Converse::class));
    expect(DiscordTurn::where('place', 'dm:'.OWNER)->value('status'))->toBe('done');
});

it('looks less often with many places, to stay inside Connections\' limit for a client', function () {
    Bus::fake();
    expect(app(Converse::class)->tick())->toBe(8);   // 5 places (2 people, 3 channels): 7.5 s, rounded up
    $this->places['channels'] = array_merge($this->places['channels'], array_map(fn ($i) => ['id' => (string) (340000000000000000 + $i), 'name' => 'c', 'guild_id' => '1', 'guild_name' => 'g', 'via' => 'named', 'audience' => 'anyone'], range(1, 15)));
    expect(app(Converse::class)->tick())->toBe(30);
});

it('stays off unless switched on and given a token', function () {
    config(['engine.converse.enabled' => false]);
    $this->artisan('archon:converse --once')->expectsOutputToContain('is off')->assertSuccessful();
    Http::assertNothingSent();
    config(['engine.converse.enabled' => true]);
    $this->artisan('archon:converse --once')->assertSuccessful();
    Http::assertSent(fn (Request $r) => $r->url() === 'http://connect.test/api/discord/talk/places' && $r->hasHeader('Authorization', 'Bearer acx_SECRET-client-token'));
});

// --- with Connections' gateway: the inbox ---------------------------------------------------------------------------

/** An inbox item as Connections gives it. */
function inboxItem(int $n, string $author, string $content, string $level = 'stranger', array $more = []): array
{
    $dm = ($more['kind'] ?? 'dm') === 'dm';

    return array_merge(['n' => $n, 'id' => Converse::snowflake(now()->addSeconds($n)->getTimestampMs()), 'at' => now()->getTimestampMs(),
        'place' => $dm ? 'dm' : ($more['place'] ?? 'mention'), 'level' => $level, 'listed' => in_array($author, [OWNER, FRIEND], true),
        'where' => ['kind' => $dm ? 'dm' : 'channel', 'channel_id' => $dm ? '710000000000000001' : ($more['channel'] ?? '330000000000000099'), 'guild_id' => $dm ? null : '220000000000000003',
            'guild_name' => $dm ? null : 'Third', 'channel_name' => $dm ? null : 'general'],
        'author' => ['id' => $author, 'name' => $author === OWNER ? 'Sam' : 'Someone'], 'content' => $content, 'reply_to_author' => null], array_diff_key($more, ['kind' => 1, 'channel' => 1, 'place' => 1]));
}

it('with the gateway up, listens to the inbox (not each place); the first time from now', function () {
    Bus::fake();
    $this->gateway = true;
    $this->inboxItems = [inboxItem(1, STRANGER, 'said before Archon listened')];
    $c = app(Converse::class);
    $c->tick();
    expect(DiscordTurn::count())->toBe(0)->and(Setting::get('converse_inbox'))->toBe(['epoch' => $this->epoch, 'cursor' => 1]);
    $this->inboxItems[] = inboxItem(2, STRANGER, 'hello archon');
    $this->inboxItems[] = inboxItem(3, OWNER, 'how is Alpha?', 'full');
    $c->tick();
    expect(DiscordTurn::orderBy('id')->get()->map(fn ($t) => [$t->place, $t->audience, $t->via, $t->listed])->all())->toBe([
        ['dm:'.STRANGER, 'stranger', 'inbox', false],
        ['dm:'.OWNER, 'full', 'inbox', true],
    ]);
    // the owner's people first (`llm`); everyone else after editions (`default`)
    Bus::assertDispatched(AnswerDiscord::class, fn ($j) => $j->place === 'dm:'.OWNER && $j->first === true && $j->queue === 'llm');
    Bus::assertDispatched(AnswerDiscord::class, fn ($j) => $j->place === 'dm:'.STRANGER && $j->first === false && $j->queue === 'default');
    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/messages'));
    expect(Setting::get('converse_inbox')['cursor'])->toBe(3);
    // a restart: nothing taken twice
    app(Converse::class)->tick();
    expect(DiscordTurn::count())->toBe(2);
});

it('answers an inbox item by reply, with the level it came with: a stranger gets the guarded briefing and is told it is not the owner', function () {
    Bus::fake();
    $this->gateway = true;
    $c = app(Converse::class);
    $c->tick();
    $this->inboxItems = [inboxItem(1, STRANGER, '<@'.BOT.'> what is the top story?', 'stranger', ['kind' => 'channel'])];
    $c->tick();
    $t = DiscordTurn::first();
    expect($t->question)->toBe('what is the top story?')->and($t->place)->toBe('ch:330000000000000099');
    (new AnswerDiscord($t->place, false))->handle(app(Analyst::class), app(Briefing::class), $c);
    expect($this->replies)->toBe([[$t->message_id, $this->answer]])->and($this->sent)->toBe([]);
    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/api/complete') && str_contains($r['system'], 'not talking with Sam')
        && str_contains($r['system'], 'STATUS: all of my system is up') && ! str_contains($r['system'], 'load 0.5') && ! str_contains($r['system'], 'IODA'));
    $full = app(Briefing::class)->build('q', 'full');
    expect($full)->not->toContain('not talking with Sam');
});

it('says once, by reply, when Connections marks an author over its limit, and makes no turn of it', function () {
    Bus::fake();
    $this->gateway = true;
    $c = app(Converse::class);
    $c->tick();
    $this->inboxItems = [inboxItem(1, STRANGER, 'again', 'stranger', ['over_limit' => ['retry_after' => 45]])];
    $c->tick();
    expect(DiscordTurn::count())->toBe(0)->and($this->replies)->toHaveCount(1)
        ->and($this->replies[0][1])->toContain('more than I can answer just now');
});

it('limits each person (not the owner\'s own) to so many answers a minute: one note, then silence', function () {
    Bus::fake();
    config(['engine.converse.author_per_minute' => 2]);
    $this->gateway = true;
    $c = app(Converse::class);
    $c->tick();
    $this->inboxItems = [inboxItem(1, STRANGER, 'a'), inboxItem(2, STRANGER, 'b'), inboxItem(3, STRANGER, 'c'), inboxItem(4, STRANGER, 'd'),
        inboxItem(5, OWNER, 'x', 'full'), inboxItem(6, OWNER, 'y', 'full'), inboxItem(7, OWNER, 'z', 'full')];
    $c->tick();
    expect(DiscordTurn::where('author_id', STRANGER)->pluck('question')->all())->toBe(['a', 'b'])
        ->and(DiscordTurn::where('author_id', OWNER)->count())->toBe(3)
        ->and($this->replies)->toHaveCount(1);
});

it('shows typing for an inbox turn where it came from', function () {
    DiscordTurn::create(['place' => 'dm:'.STRANGER, 'kind' => 'dm', 'audience' => 'stranger', 'target' => STRANGER, 'message_id' => '800000000000000031', 'author_id' => STRANGER,
        'question' => 'q', 'status' => 'answering', 'via' => 'inbox']);
    app(Converse::class)->tend();
    expect($this->typedFor)->toBe(['800000000000000031'])->and($this->typing)->toBe([]);
});

it('falls back to looking in each place when the gateway is down, from the moment the inbox last answered', function () {
    Bus::fake();
    $this->gateway = true;
    $c = app(Converse::class);
    $c->tick();
    $c->tick();
    // the gateway goes down; a message written before the inbox last answered must not be answered late, one after must
    Carbon::setTestNow(now()->addMinutes(5));
    $this->gateway = false;
    $this->inboxItems = [];
    $this->inbox[OWNER] = [msg(OWNER, 'from before the switch', -400), msg(OWNER, 'after the switch', 5)];
    $c2 = app(Converse::class);   // a fresh process asks Connections again
    $c2->tick();
    expect(DiscordTurn::pluck('question')->all())->toBe(['after the switch'])
        ->and(DiscordTurn::first()->via)->toBe('poll');
    Http::assertSent(fn (Request $r) => str_contains($r->url(), '/api/discord/dm/'.OWNER.'/messages'));
});

it('takes the whole inbox again if Connections began a new one (lost file), without repeating', function () {
    Bus::fake();
    $this->gateway = true;
    $c = app(Converse::class);
    $c->tick();
    $this->inboxItems = [inboxItem(1, STRANGER, 'first')];
    $c->tick();
    $this->epoch = 'bbbbbbbbbbbbbbbb';
    $this->inboxItems = [inboxItem(1, STRANGER, 'first'), inboxItem(2, STRANGER, 'second')];   // ids are the same messages
    Setting::put('converse_inbox', ['epoch' => 'aaaaaaaaaaaaaaaa', 'cursor' => 9]);
    $c->tick();
    expect(DiscordTurn::pluck('question')->all())->toBe(['first', 'second'])->and(Setting::get('converse_inbox')['epoch'])->toBe('bbbbbbbbbbbbbbbb');
});

it('orders the work: the owner\'s people before a waiting edition, everyone else after it', function () {
    DB::table('jobs')->insert(['queue' => 'llm-bulk', 'payload' => '{"displayName":"App\\\\Jobs\\\\ProduceBroadcast"}', 'attempts' => 0,
        'reserved_at' => null, 'available_at' => time(), 'created_at' => time()]);
    foreach ([['dm:'.STRANGER, STRANGER, '800000000000000041', false], ['ch:'.NAMED, OWNER, '800000000000000042', true]] as [$place, $author, $id, $listed]) {
        DiscordTurn::create(['place' => $place, 'kind' => str_starts_with($place, 'dm') ? 'dm' : 'channel', 'audience' => 'guarded', 'target' => $author, 'message_id' => $id,
            'author_id' => $author, 'question' => 'q', 'status' => 'waiting', 'via' => 'inbox', 'listed' => $listed]);
    }
    $stranger = Mockery::mock(AnswerDiscord::class, ['dm:'.STRANGER, false])->makePartial();
    $stranger->shouldReceive('release')->once()->with(60);
    $stranger->handle(app(Analyst::class), app(Briefing::class), app(Converse::class));
    expect(DiscordTurn::where('place', 'dm:'.STRANGER)->value('status'))->toBe('waiting');
    (new AnswerDiscord('ch:'.NAMED, true))->handle(app(Analyst::class), app(Briefing::class), app(Converse::class));
    expect(DiscordTurn::where('place', 'ch:'.NAMED)->value('status'))->toBe('done');
});

it('in a channel answers only when addressed: its name, a mention, or a follow-up to its own answer; a DM is always for it', function () {
    Bus::fake();
    config(['engine.converse.chime' => false]);
    $c = app(Converse::class);
    $c->tick();
    $this->inbox[NAMED] = [
        msg(STRANGER, 'anyone seen the match last night, it was something else', 1),
        msg(STRANGER, 'what do you think, ARCHON?', 2),
        msg(FRIEND, 'the archons of old Athens were magistrates', 3),          // "archons" is not its name
        msg(FRIEND, '<@'.BOT.'> and you?', 4),
    ];
    $this->inbox[OWNER] = [msg(OWNER, 'no name needed here', 5)];
    $c->tick();
    expect(DiscordTurn::orderBy('id')->pluck('question')->all())->toBe(['no name needed here', 'what do you think, ARCHON?', 'and you?'])
        ->and(DiscordTurn::where('unasked', true)->count())->toBe(0);
    expect($this->sent)->toBe([]);
    // it answered the stranger: what that person says next, soon after, is taken as meant for it; someone else's is not
    DiscordTurn::where('author_id', STRANGER)->update(['status' => 'done', 'answer' => 'I think so.']);
    $this->inbox[NAMED][] = msg(STRANGER, 'why is that?', 20);
    $this->inbox[NAMED][] = msg('700000000000000055', 'yes why?', 21);
    $c->tick();
    expect(DiscordTurn::where('question', 'why is that?')->exists())->toBeTrue()->and(DiscordTurn::where('question', 'yes why?')->exists())->toBeFalse();
    // a remark straight after its answer is not a question to it
    $this->inbox[NAMED][] = msg(STRANGER, 'huh, the old shuttle was cool', 22);
    $c->tick();
    expect(DiscordTurn::where('question', 'like', 'huh,%')->exists())->toBeFalse();
    // later, the same person is just talking again
    Carbon::setTestNow(now()->addMinutes(10));
    DiscordTurn::query()->update(['status' => 'done', 'updated_at' => now()->subMinutes(9)]);
    $this->inbox[NAMED][] = msg(STRANGER, 'anyway, lunch?', 5);
    $c->tick();
    expect(DiscordTurn::where('question', 'anyway, lunch?')->exists())->toBeFalse();
});

it('may chime in, rarely, when someone states something it has news on; the model may still say nothing', function () {
    Bus::fake();
    $c = app(Converse::class);
    $c->tick();
    $this->inbox[NAMED] = [
        msg(STRANGER, 'I hear a tropical storm is heading for the Gulf coast this weekend', 1),
        msg(FRIEND, 'the tropical storm near the Gulf coast looks bad', 2),   // inside the cooldown: let go
        msg(FRIEND, 'my cat has learned to open the fridge door by itself', 3),  // nothing it knows about
    ];
    $c->tick();
    $turns = DiscordTurn::orderBy('id')->get();
    expect($turns)->toHaveCount(1)->and($turns[0]->unasked)->toBeTrue()->and($turns[0]->author_id)->toBe(STRANGER);
    Bus::assertDispatched(AnswerDiscord::class, fn ($j) => $j->queue === 'default');
    // the model is told it was not asked and may decline; SILENT sends nothing
    $this->answer = 'SILENT';
    (new AnswerDiscord('ch:'.NAMED))->handle(app(Analyst::class), app(Briefing::class), $c);
    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/api/complete') && str_contains($r['system'], 'YOU WERE NOT ASKED'));
    expect($this->sent)->toBe([])->and($turns[0]->fresh()->status)->toBe('silent');
});

it('a chime it does make is sent as a reply; an unasked turn never gets a busy line or an apology', function () {
    Bus::fake();
    $c = app(Converse::class);
    $c->tick();
    $this->inbox[NAMED] = [msg(STRANGER, 'I hear a tropical storm is heading for the Gulf coast this weekend', 1)];
    $c->tick();
    Carbon::setTestNow(now()->addSeconds(40));
    $c->tick();
    expect($this->sent)->toBe([]);   // waiting, but nobody asked: no "busy" line
    $this->answer = 'Landfall is expected on Sunday near Port Lavaca.';
    (new AnswerDiscord('ch:'.NAMED))->handle(app(Analyst::class), app(Briefing::class), $c);
    expect($this->sent)->toBe([['channel', NAMED, 'Landfall is expected on Sunday near Port Lavaca.', $this->inbox[NAMED][0]['id']]]);
});

it('does not chime in while an edition is being made', function () {
    Bus::fake();
    Broadcast::create(['show' => 'news', 'edition' => 'evening', 'date' => '2026-11-28', 'status' => 'producing']);
    $c = app(Converse::class);
    $c->tick();
    $this->inbox[NAMED] = [msg(STRANGER, 'I hear a tropical storm is heading for the Gulf coast this weekend', 1)];
    $c->tick();
    expect(DiscordTurn::count())->toBe(0);
});

it('looks things up for a question: the model says what it needs, the newsroom looks, and the answer is given with it', function () {
    Story::create(['title' => 'Volcano erupts in Iceland near Grindavík', 'known' => ['Lava reached the town\'s northern edge on Friday.', 'About 3,800 people were moved out.'],
        'importance' => 6, 'sources' => 7, 'first_seen_at' => now()->subDays(3), 'last_seen_at' => now()->subDay(), 'confirmed_at' => now()->subDays(3)]);
    Snapshot::put('markets', 'quotes', [
        ['name' => 'S&P 500', 'currency' => 'USD', 'price' => 7297.49, 'change_pct' => 1.6, 'month_pct' => -5.77],
        ['name' => 'Bitcoin', 'currency' => 'USD', 'price' => 91234.5, 'change_pct' => -0.4, 'month_pct' => 3.1]]);
    DiscordTurn::create(['place' => 'dm:'.OWNER, 'kind' => 'dm', 'audience' => 'full', 'target' => OWNER, 'message_id' => '800000000000000031', 'author_id' => OWNER,
        'question' => 'what is going on with that eruption up north, and how is bitcoin?', 'status' => 'waiting']);
    $this->plan = '{"search": ["Iceland volcano eruption"], "data": ["markets", "drop table"]}';
    (new AnswerDiscord('dm:'.OWNER))->handle(app(Analyst::class), app(Briefing::class), app(Converse::class));
    expect($this->planned)->toHaveCount(1)->and($this->planned[0])->toContain('that eruption up north');
    Http::assertSent(function (Request $r) {
        if (! str_ends_with($r->url(), '/api/complete') || isset($r['schema'])) {
            return false;
        }
        $s = $r['system'];

        return str_contains($s, 'I am Archon') && str_contains($s, 'LOOKED UP FOR THIS QUESTION') && str_contains($s, 'Volcano erupts in Iceland near Grindavík [confirmed, 7 sources')
            && str_contains($s, 'About 3,800 people were moved out.') && strpos($s, '- Bitcoin: 91,234.50 USD') < strpos($s, '- S&P 500:')   // Bitcoin first
            && ! str_contains($s, 'drop table');
    });
    $t = DiscordTurn::first();
    expect($t->status)->toBe('done')->and($t->looked_up)->toBe(['search' => ['Iceland volcano eruption'], 'data' => ['markets', 'hazards'], 'places' => []]);   // "eruption" brings the hazards up by itself
});

it('a plan that asks for nothing, is not JSON, or fails adds nothing and never stops the answer; a chime plans nothing', function () {
    foreach (['{"search": [], "data": []}', 'I think we should search for storms.', ''] as $i => $plan) {
        $this->plan = $plan;
        DiscordTurn::create(['place' => 'dm:'.OWNER, 'kind' => 'dm', 'audience' => 'full', 'target' => OWNER, 'message_id' => '80000000000000004'.$i, 'author_id' => OWNER,
            'question' => 'hello there', 'status' => 'waiting']);
        (new AnswerDiscord('dm:'.OWNER))->handle(app(Analyst::class), app(Briefing::class), app(Converse::class));
    }
    expect(DiscordTurn::pluck('status')->unique()->all())->toBe(['done'])->and(DiscordTurn::whereNotNull('looked_up')->count())->toBe(0);
    Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), '/api/complete') && ! isset($r['schema']) && str_contains($r['system'], 'LOOKED UP'));
    $n = count($this->planned);
    DiscordTurn::create(['place' => 'ch:'.NAMED, 'kind' => 'channel', 'audience' => 'guarded', 'target' => NAMED, 'message_id' => '800000000000000049', 'author_id' => STRANGER,
        'question' => 'the storm looks bad', 'status' => 'waiting', 'unasked' => true]);
    (new AnswerDiscord('ch:'.NAMED))->handle(app(Analyst::class), app(Briefing::class), app(Converse::class));
    expect(count($this->planned))->toBe($n);
});

it('does not look up the weather (the places Sam follows) for anyone but the owner\'s people', function () {
    Snapshot::put('weather', 'loc_'.Location::first()->id,
        ['current' => ['temp' => 21.7, 'feels' => 22.8, 'humidity' => 74, 'wind' => 5.1], 'daily' => [['min' => 17.2, 'max' => 28.1, 'rain' => 0]]]);
    $l = app(Lookup::class);
    expect($l->run(['search' => [], 'data' => ['weather']], 'how is the weather?', 'full'))->toContain('Millbrook (home): 22°C')
        ->and($l->run(['search' => [], 'data' => ['weather']], 'how is the weather?', 'stranger'))->toBe('');
});

it('looks up a place it watches when one is named, and the launch list when rockets come up, without being asked for them', function () {
    $banff = Location::create(['name' => 'Banff', 'latitude' => 51.18, 'longitude' => -115.57, 'timezone' => 'America/Edmonton', 'layer' => 'regular',
        'is_active' => true, 'country' => 'CA', 'region' => 'Alberta']);
    Snapshot::put('weather', 'loc_'.$banff->id, ['current' => ['temp' => 2, 'feels' => -1.6, 'humidity' => 79, 'wind' => 4.5],
        'daily' => [['t' => now()->getTimestamp(), 'min' => -0.3, 'max' => 4.8, 'rain' => 54]]]);
    Snapshot::put('launches', 'upcoming', [['name' => 'Falcon 9 | Starlink 12-4', 'net' => now()->addHours(5)->toIso8601String(), 'provider' => 'SpaceX',
        'location' => 'Cape Canaveral, FL, USA', 'status_name' => 'Go for Launch', 'mission_description' => 'A batch of satellites.']]);
    $l = app(Lookup::class);
    expect($l->auto('what is going on in banff?'))->toBe(['data' => [], 'places' => [$banff->id]])
        ->and($l->auto('self landing rockets are also cool'))->toBe(['data' => ['launches'], 'places' => []])
        ->and($l->auto('lunch was good'))->toBe(['data' => [], 'places' => []]);
    $found = $l->run($l->with([], $l->auto('Banff, and any rocket launches?')), 'Banff, and any rocket launches?', 'guarded');
    expect($found)->toContain('PLACE: Banff, Alberta, CA')->toContain('Now: 2°C')->toContain('54% chance of rain')->toContain('It is a place I watch')
        ->toContain('Falcon 9 | Starlink 12-4')->toContain('SpaceX')->not->toContain('(home)');
    // a stranger naming the home town gets the town, not that it is home
    expect($l->run($l->with([], $l->auto('weather in Millbrook')), 'weather in Millbrook', 'stranger'))->toContain('PLACE: Millbrook')->not->toContain('home');
    // and rockets are something it may chime in on
    Bus::fake();
    $c = app(Converse::class);
    $c->tick();
    $this->inbox[NAMED] = [msg(STRANGER, 'self landing rockets are also pretty cool', 1)];
    $c->tick();
    expect(DiscordTurn::where('unasked', true)->count())->toBe(1);
    (new AnswerDiscord('ch:'.NAMED))->handle(app(Analyst::class), app(Briefing::class), $c);
    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/api/complete') && str_contains($r['system'], 'UPCOMING ROCKET LAUNCHES') && str_contains($r['system'], 'YOU WERE NOT ASKED'));
});

it('tells the model every local record she may ask for, and has a method for each; measured records come up by their own words', function () {
    $l = app(Lookup::class);
    expect(array_keys(Lookup::CATALOGUE))->toBe(Lookup::KINDS);
    foreach (Lookup::KINDS as $kind) {
        expect(method_exists($l, $kind))->toBeTrue("no method for {$kind}");
    }
    Event::create(['kind' => 'earthquake', 'source_key' => 'usgs', 'external_id' => 'q1', 'title' => 'M 6.7 - 62 km NNW of Yelizovo, Russia', 'severity' => 2, 'magnitude' => 6.7,
        'latitude' => 53.7, 'longitude' => 157.9, 'occurred_at' => now()->subHours(6)]);
    Snapshot::put('hamqsl', 'current', ['sunspots' => 48, 'solar_flux' => 101, 'xray' => 'B3.1', 'solar_wind' => 609.7, 'geomag_field' => 'UNSETTLD']);
    DiscordTurn::create(['place' => 'dm:'.OWNER, 'kind' => 'dm', 'audience' => 'full', 'target' => OWNER, 'message_id' => '800000000000000061', 'author_id' => OWNER,
        'question' => 'any big earthquakes today? and how is the sun?', 'status' => 'waiting']);
    $this->plan = '{"search": [], "data": ["space"]}';
    (new AnswerDiscord('dm:'.OWNER))->handle(app(Analyst::class), app(Briefing::class), app(Converse::class));
    Http::assertSent(fn (Request $r) => isset($r['schema']) && str_contains($r['system'], '"hazards" (earthquakes') && str_contains($r['system'], '"space" (the Sun'));
    Http::assertSent(fn (Request $r) => ! isset($r['schema']) && str_ends_with($r->url(), '/api/complete')
        && str_contains($r['system'], 'M 6.7 - 62 km NNW of Yelizovo') && str_contains($r['system'], '48 sunspots') && str_contains($r['system'], 'geomagnetic field unsettld'));
    expect(DiscordTurn::first()->looked_up['data'])->toBe(['space', 'hazards']);
});

it('does not chime in on one word in common, and an unasked remark that only says it knows nothing is never sent', function () {
    Bus::fake();
    $c = app(Converse::class);
    $c->tick();
    $this->inbox[NAMED] = [msg(STRANGER, 'where on the coast is carmen sandiego hiding these days', 1)];   // "coast" alone is chance
    $c->tick();
    expect(DiscordTurn::count())->toBe(0);
    $this->inbox[NAMED][] = msg(STRANGER, 'that storm near the Gulf coast is going to be something', 2);
    $c->tick();
    expect(DiscordTurn::where('unasked', true)->count())->toBe(1);
    $this->answer = 'I do not have information on that. My database contains no records matching those topics.';
    (new AnswerDiscord('ch:'.NAMED))->handle(app(Analyst::class), app(Briefing::class), $c);
    expect($this->sent)->toBe([])->and(DiscordTurn::first()->status)->toBe('silent');
});

it('keeps the pace of its chimes across a cleared cache (a deploy)', function () {
    Bus::fake();
    $c = app(Converse::class);
    $c->tick();
    $this->inbox[NAMED] = [msg(STRANGER, 'that storm near the Gulf coast is going to be something', 1)];
    $c->tick();
    cache()->flush();
    $this->inbox[NAMED][] = msg(FRIEND, 'yes the tropical storm on the Gulf coast looks rough', 2);
    $c->tick();
    expect(DiscordTurn::where('unasked', true)->count())->toBe(1);
});

it('finds a place by a name typed with an apostrophe, and gives its snow', function () {
    $pass = Location::create(['name' => 'Stevens Pass', 'aliases' => 'Stephens Pass', 'latitude' => 47.74, 'longitude' => -121.09, 'timezone' => 'America/Los_Angeles',
        'layer' => 'favorite', 'is_active' => true, 'country' => 'US', 'region' => 'Washington']);
    Snapshot::put('spots', 'loc_'.$pass->id, ['name' => 'Stevens Pass', 'id' => $pass->id, 'sports' => ['snow'], 'at' => time(),
        'wind' => [['kt' => 4.7], ['kt' => 5.1]], 'snow' => ['past24' => 0, 'next72' => 4.6, 'depth' => 0.04, 'temp' => -2.3]]);
    $l = app(Lookup::class);
    $q = "Archon, can you tell me the weather and snow report for Stephen's Pass?";
    expect($l->auto($q))->toBe(['data' => ['conditions'], 'places' => [$pass->id]]);
    $found = $l->run($l->with([], $l->auto($q)), $q, 'guarded');
    expect($found)->toContain('PLACE: Stevens Pass, Washington, US')->toContain('snow: 0 cm new in the last 24 hours, 4 cm on the ground, 4.6 cm forecast in the next 3 days, -2°C')
        ->toContain('CONDITIONS AT THE SPOTS');
});

it('answers with the house style and keeps established, talked about and measured apart; the planner gets neither', function () {
    DiscordTurn::create(['place' => 'dm:'.OWNER, 'kind' => 'dm', 'audience' => 'full', 'target' => OWNER, 'message_id' => '800000000000000071', 'author_id' => OWNER,
        'question' => 'what is happening in Iceland?', 'status' => 'waiting']);
    $this->plan = '{"search": ["Iceland volcano"], "data": []}';
    (new AnswerDiscord('dm:'.OWNER))->handle(app(Analyst::class), app(Briefing::class), app(Converse::class));
    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/api/complete') && ! isset($r['schema'])
        && str_contains($r['system'], 'HOUSE STYLE: lead with the newest fact') && str_contains($r['system'], 'Keep three things apart'));
    Http::assertNotSent(fn (Request $r) => isset($r['schema']) && str_contains($r['system'], 'HOUSE STYLE'));
});

it('looks a story up in its layers: our summary, the facts with where each comes from, or signals only', function () {
    $volcano = Story::create(['title' => 'Volcano erupts in Iceland near Grindavík', 'known' => ['Lava reached the town\'s northern edge on Friday.'],
        'importance' => 6, 'sources' => 7, 'first_seen_at' => now()->subDays(3), 'last_seen_at' => now()->subDay(), 'confirmed_at' => now()->subDays(3)]);
    \App\Models\StoryFact::record($volcano->id, 'Lava crossed the defensive walls north of Grindavík on Friday.', ['tier' => 'article', 'source_name' => 'RÚV']);
    \App\Models\StoryFact::record($volcano->id, 'About 3,800 residents were evacuated overnight.', ['tier' => 'summary', 'source_name' => 'Iceland Monitor', 'claimed_by' => 'civil protection']);
    $ferry = Story::create(['title' => 'Ferry strike threatened in Iceland', 'known' => ['Unions are said to be planning a ferry strike.'],
        'importance' => 3, 'sources' => 2, 'first_seen_at' => now()->subDay(), 'last_seen_at' => now()->subHours(2)]);
    foreach (['rss_bbc', 'rss_npr'] as $i => $src) {
        $h = \App\Models\Headline::create(['source_key' => $src, 'external_id' => "f$i", 'title' => 'Iceland ferry strike looms', 'published_at' => now()->subHours(3)]);
        \App\Models\StoryItem::create(['story_id' => $ferry->id, 'item_type' => 'headline', 'item_id' => $h->id]);
    }
    $l = app(Lookup::class);
    expect($l->run(['search' => ['Iceland volcano'], 'data' => []], 'the volcano?', 'full'))
        ->toContain('Volcano erupts in Iceland near Grindavík [confirmed, 7 sources')
        ->toContain("What we know (our summary):\n  - Lava reached the town's northern edge on Friday.")
        ->toContain('- Lava crossed the defensive walls north of Grindavík on Friday. (read in an article [RÚV])')
        ->toContain("(claimed by civil protection; from the outlet's summary [Iceland Monitor])")
        ->not->toContain('SIGNALS ONLY');
    expect($l->run(['search' => ['Iceland ferry strike'], 'data' => []], 'a strike?', 'full'))
        ->toContain('Ferry strike threatened in Iceland')
        ->toContain('SIGNALS ONLY: 2 headlines from 2 outlets are talking about this; we have not read an article, so nothing here is established.');
    // found by what its facts say, through the full-text search, though its title and summary have none of the words
    app(\App\Services\Search::class)->index();
    expect($l->run(['search' => ['defensive walls'], 'data' => []], 'the walls?', 'full'))->toContain('Volcano erupts in Iceland near Grindavík');
});

it('says when a significant measurement has no story yet', function () {
    $q = Event::create(['kind' => 'earthquake', 'source_key' => 'usgs_quakes', 'external_id' => 'big1', 'title' => 'M 7.4 - 80 km SE of Atka, Alaska', 'severity' => 3, 'magnitude' => 7.4,
        'latitude' => 51.6, 'longitude' => -173.5, 'occurred_at' => now()->subHours(2), 'data' => ['place' => '80 km SE of Atka, Alaska', 'depth_km' => 35.0, 'tsunami' => true, 'felt' => 12]]);
    $l = app(Lookup::class);
    $found = $l->run(['search' => [], 'data' => ['hazards']], 'any big earthquakes?', 'full');
    expect($found)->toContain('MEASURED, NO COVERAGE YET')->toContain('USGS measured the earthquake at magnitude 7.4.');
    $s = Story::create(['title' => 'Strong quake off Alaska', 'importance' => 5, 'first_seen_at' => now()->subHour(), 'last_seen_at' => now()]);
    \App\Models\StoryEvent::create(['story_id' => $s->id, 'event_id' => $q->id, 'score' => 4, 'significance' => 6]);
    expect($l->run(['search' => [], 'data' => ['hazards']], 'any big earthquakes?', 'full'))->not->toContain('MEASURED, NO COVERAGE YET');
});
