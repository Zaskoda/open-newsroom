<?php

namespace App\Services;

use App\Jobs\AnswerDiscord;
use App\Models\Broadcast;
use App\Models\DiscordTurn;
use App\Models\Setting;
use App\Support\Notify;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Archon on Discord: the looking and the sending. `php artisan archon:converse` calls tick() over and over.
 *
 * Two ways to hear, chosen each round by what Connections says (places()['gateway']['up']):
 *   inbox    Connections holds Discord's gateway and keeps what is said to Archon (DMs from anyone who shares a
 *            server with it, mentions where it may write, messages in its channels). One long poll brings them, each
 *            with how frankly to answer (level: full, guarded, stranger) and whether the author is one of the owner's
 *            people. The cursor and the inbox's epoch are kept in Setting `converse_inbox`; the first time, it starts
 *            from now. Answers go back with reply (to that message, where it came from).
 *   places   the fallback, while the gateway is down: each of the owner's people and channels is looked at in turn,
 *            as below. On the way from the inbox to this, each place starts from the last moment the inbox answered,
 *            so nothing from before is answered late.
 *
 *   1. Ask Connections where the places are (once a minute): the owner's people (DMs) and channels (listed by id, or
 *      matched by name). Nobody is configured twice: the list lives on Connections' Discord card.
 *   2. In each place, the messages since the last one handled (kept per place in Setting `converse_cursors`, saved
 *      after each message, so a restart neither repeats nor loses one; a place seen for the first time starts from
 *      now, so old history is never answered).
 *   3. A message to answer (from a person allowed there, not a bot, with words in it) becomes a DiscordTurn and an
 *      AnswerDiscord job on the queue the rest of the model work uses: DMs on `llm` (first), channels on `default`.
 *      The one queue worker runs them one at a time, and never while a show is being produced: a question waits its
 *      turn. If it will wait (a show in production, or 20 s gone by), one holding line is sent.
 *   4. While the model works on a turn, "typing…" is shown there; an answer that could not be sent is tried again a few
 *      times; a question that waited an hour gets an apology instead.
 *
 * A DM is a conversation with Archon: every message there is for it. A channel is not (it once treated every
 * message in a channel as a question): there it answers when it is addressed (a mention, the word "archon",
 * or a follow-up to its own answer), and otherwise keeps out of it, save for a rare remark when people are talking
 * about something it has news on (an `unasked` turn: the model may answer SILENT, and nothing is sent). In a channel open to anyone
 * the answer is guarded (Services\Briefing) and limited per channel (channel_per_minute, channel_per_hour).
 */
class Converse
{
    public const MAX = 2000;   // Discord's limit per message (counted here in UTF-16 units, as Connections counts)

    private ?array $places = null;

    private int $placesAt = 0;

    /** @var array<string, int> place → when "typing…" was last sent */
    private array $typedAt = [];

    public function __construct(private Connect $connect) {}

    /**
     * One look round every place, then the waiting turns. Connections down: an error for the command to log.
     * → seconds to wait before the next look: `poll`, or longer with many places, so that the looks stay near 40 a
     * minute (Connections allows a client 60, and sends and typing need some of them).
     */
    public function tick(): int
    {
        $places = $this->places();
        if (! empty($places['gateway']['up'])) {
            $this->listen((string) ($places['bot']['id'] ?? ''));
            $this->tend();

            return 0;   // the long poll did the waiting
        }
        if (Setting::get('converse_mode') === 'inbox') {
            // from the inbox back to looking at each place: from when the inbox last answered, not from long ago
            $since = self::snowflake((int) Setting::get('converse_inbox_seen', now()->getTimestampMs()));
            Setting::put('converse_cursors', collect($this->targets($places))->mapWithKeys(fn ($p) => [$p['place'] => $since])->all());
            Setting::put('converse_mode', 'places');
        }
        $bot = (string) ($places['bot']['id'] ?? '');
        $targets = $this->targets($places);
        foreach ($targets as $p) {
            try {
                $this->look($p, $bot);
            } catch (ConnectError $e) {
                // one place refused (renamed away, the bot removed from a server): the others go on
                logger()->warning("converse: {$p['place']}: {$e->getMessage()}");
            }
        }
        $this->tend();

        return max((int) config('engine.converse.poll', 5), (int) ceil(count($targets) * 1.5));
    }

    public function places(bool $fresh = false): array
    {
        if ($fresh || ! $this->places || time() - $this->placesAt >= (int) config('engine.converse.places_every', 60)) {
            $this->places = $this->connect->places();
            $this->placesAt = time();
        }

        return $this->places;
    }

    /**
     * The inbox: wait (up to 25 s, or 5 s while an answer is being worked on, so "typing…" keeps going) for what was
     * said to Archon, and take each item in order.
     */
    private function listen(string $bot): void
    {
        $saved = Setting::get('converse_inbox');
        $busy = DiscordTurn::whereIn('status', ['waiting', 'answering'])->exists();
        $r = $this->connect->inbox($saved['cursor'] ?? 0, $saved ? ($busy ? 5 : 25) : 0);
        Setting::put('converse_mode', 'inbox');
        Setting::put('converse_inbox_seen', now()->getTimestampMs());
        if (empty($r['gateway']['up'])) {
            $this->places = null;   // the gateway went down: ask again where things stand (and fall back to the places)
        }
        if (! $saved) {
            // the first time: from now on (whatever the inbox already holds was said before Archon listened here)
            Setting::put('converse_inbox', ['epoch' => $r['epoch'] ?? null, 'cursor' => (int) ($r['cursor'] ?? 0)]);

            return;
        }
        $items = $r['items'] ?? [];
        if (($r['epoch'] ?? null) !== ($saved['epoch'] ?? null)) {
            // Connections lost its inbox file and began again: take what it holds (message ids keep it from repeats)
            $items = ($r['epoch'] ?? null) ? $this->connect->inbox(0, 0)['items'] ?? [] : $items;
        }
        foreach ($items as $item) {
            $this->takeItem($item, $bot);
            Setting::put('converse_inbox', ['epoch' => $r['epoch'] ?? null, 'cursor' => (int) $item['n']]);
        }
        if (! $items) {
            Setting::put('converse_inbox', ['epoch' => $r['epoch'] ?? null, 'cursor' => (int) ($r['cursor'] ?? ($saved['cursor'] ?? 0))]);
        }
    }

    /** One inbox item: a note if its author went over Connections' limit, else a turn and a job. */
    public function takeItem(array $item, string $bot): ?DiscordTurn
    {
        $dm = ($item['where']['kind'] ?? '') === 'dm';
        $author = (string) ($item['author']['id'] ?? '');
        $p = ['place' => $dm ? "dm:{$author}" : 'ch:'.($item['where']['channel_id'] ?? ''), 'kind' => $dm ? 'dm' : 'channel',
            'target' => $dm ? $author : (string) ($item['where']['channel_id'] ?? ''), 'audience' => in_array($item['level'] ?? '', ['full', 'guarded', 'stranger'], true) ? $item['level'] : 'stranger',
            'via' => 'inbox', 'listed' => (bool) ($item['listed'] ?? false), 'spot' => (string) ($item['place'] ?? '')];
        if (! empty($item['over_limit'])) {
            $wait = (int) ($item['over_limit']['retry_after'] ?? 60);
            $this->reply((string) $item['id'], 'You\'ve sent me more than I can answer just now; I\'ll answer you again in '.($wait > 120 ? ceil($wait / 60).' minutes' : 'a minute').'.');

            return null;
        }
        $m = ['id' => (string) $item['id'], 'author' => ['id' => $author, 'name' => $item['author']['name'] ?? '', 'bot' => false], 'content' => $item['content'] ?? '', 'type' => 0];

        return $this->take($p + ['allowed' => null], $m, $bot);
    }

    /** The places as the answerer sees them: who may be answered, and what the briefing may tell. */
    public function targets(array $places): array
    {
        $people = collect($places['people'] ?? [])->pluck('id')->map(fn ($id) => (string) $id)->all();
        $out = [];
        foreach ($places['people'] ?? [] as $p) {
            $out[] = ['place' => "dm:{$p['id']}", 'kind' => 'dm', 'target' => (string) $p['id'], 'audience' => 'full', 'allowed' => [(string) $p['id']],
                'listed' => true, 'label' => 'a private message from '.($p['name'] ?? 'someone')];
        }
        foreach ($places['channels'] ?? [] as $c) {
            // only a channel the owner listed for "only the people on my list" gets the full briefing; a named one is
            // always open to anyone (Connections says so too), and so always guarded
            $vetted = ($c['via'] ?? '') === 'listed' && ($c['audience'] ?? '') === 'people';
            $out[] = ['place' => "ch:{$c['id']}", 'kind' => 'channel', 'target' => (string) $c['id'], 'audience' => $vetted ? 'full' : 'guarded',
                'allowed' => $vetted ? $people : null, 'people' => $people, 'label' => '#'.($c['name'] ?? '?').' in '.($c['guild_name'] ?? '?')];
        }

        // the owner's private messages first: they are answered first, too (their jobs go on `llm`)
        return $out;
    }

    private function look(array $p, string $bot): void
    {
        $cursors = Setting::get('converse_cursors', []);
        $cursor = $cursors[$p['place']] ?? null;
        if (! $cursor) {
            // first time here: from now on, and nothing of what was said before
            $this->saveCursor($p['place'], self::snowflake());

            return;
        }
        foreach ($this->connect->messages($p['kind'], $p['target'], $cursor) as $m) {
            if (! self::later((string) $m['id'], $cursor)) {
                continue;
            }
            $this->take($p, $m, $bot);
            $cursor = (string) $m['id'];
            $this->saveCursor($p['place'], $cursor);
        }
    }

    private function saveCursor(string $place, string $id): void
    {
        $c = Setting::get('converse_cursors', []);
        $c[$place] = $id;
        Setting::put('converse_cursors', $c);
    }

    /** Should this message be answered? If so, it becomes a turn and a job. */
    public function take(array $p, array $m, string $bot): ?DiscordTurn
    {
        $author = (string) ($m['author']['id'] ?? '');
        if (! empty($m['author']['bot']) || $author === $bot || $author === '') {
            return null;   // its own messages and other bots': never
        }
        if (! in_array((int) ($m['type'] ?? 0), [0, 19], true)) {
            return null;   // joins, pins and other system messages
        }
        if ($p['allowed'] !== null && ! in_array($author, $p['allowed'], true)) {
            return null;   // not one of the people answered here
        }
        $question = trim(preg_replace('/<@!?'.preg_quote($bot, '/').'>/', '', (string) ($m['content'] ?? '')));
        if ($question === '') {
            return null;
        }
        // one of the owner's people: answered first, and never limited
        $listed = $p['listed'] ?? in_array($author, $p['people'] ?? [], true);
        $p['via'] ??= 'poll';
        // in a channel: is this for Archon? If not, it is left alone, or (rarely) considered for a remark
        $unasked = $p['kind'] === 'channel' && ! $this->addressed($p, (string) ($m['content'] ?? ''), $author, $bot);
        if ($unasked && ! $this->mayChime($p, $question)) {
            return null;
        }
        if (! $unasked && $this->overLimit($p, (string) $m['id'], $author, $listed)) {
            return null;
        }
        try {
            // in its own (nested) transaction: on PostgreSQL a refused insert spoils the transaction around it otherwise
            $turn = DB::transaction(fn () => DiscordTurn::create(['place' => $p['place'], 'kind' => $p['kind'], 'audience' => $p['audience'], 'target' => $p['target'],
                'message_id' => (string) $m['id'], 'author_id' => $author, 'author_name' => Str::limit((string) ($m['author']['name'] ?? ''), 90, ''),
                'question' => Str::limit($question, 1500), 'via' => $p['via'], 'listed' => $listed, 'unasked' => $unasked]));
        } catch (UniqueConstraintViolationException) {
            return null;   // already taken (a restart between taking it and saving the cursor, or heard both ways)
        }
        // the owner's people first (`llm`, before everything); everyone else on `default`, after a waiting edition
        AnswerDiscord::dispatch($p['place'], $listed)->onQueue($listed && ! $unasked ? 'llm' : 'default');
        if (! $unasked && Broadcast::producing()) {
            $this->hold($turn);   // it will wait for the show: say so now
        }

        return $turn;
    }

    /**
     * Is a channel message for Archon? A mention (the inbox marks those, and the words carry one), its name anywhere in
     * the words ("archon", any case), or a follow-up: the same person writing again within a few minutes of Archon's
     * answer to them there.
     */
    public function addressed(array $p, string $content, string $author, string $bot): bool
    {
        if (($p['spot'] ?? '') === 'mention' || ($bot !== '' && preg_match('/<@!?'.preg_quote($bot, '/').'>/', $content))) {
            return true;
        }
        if (preg_match('/\barchon\b/iu', $content)) {
            return true;
        }
        $last = DiscordTurn::where('place', $p['place'])->where('status', 'done')->latest('id')->first();

        // a follow-up is a question: a remark made after its answer is the channel talking again, not a word to it
        return $last && $last->author_id === $author && str_contains($content, '?')
            && $last->updated_at->gte(now()->subSeconds((int) config('engine.converse.follow_up', 180)));
    }

    /**
     * May Archon consider adding to something it was not asked? Rarely: the setting is on, the message says something
     * (not "lol"), the channel has had no such consideration lately, and the news search finds something on it. The
     * model then decides (Jobs\AnswerDiscord: it may answer SILENT).
     */
    private function mayChime(array $p, string $said): bool
    {
        $c = config('engine.converse');
        if (empty($c['chime']) || mb_strlen($said) < (int) ($c['chime_min_chars'] ?? 25)) {
            return false;
        }
        $key = "converse:chime:{$p['place']}";
        // the turns themselves also keep the pace: a deploy clears the cache, and must not let it chime again at once
        $recent = DiscordTurn::where('place', $p['place'])->where('unasked', true)
            ->where('created_at', '>=', now()->subSeconds((int) ($c['chime_every'] ?? 1800)))->exists();
        if ($recent || Cache::has($key) || Broadcast::producing()) {
            return false;   // not while a show is being made: an unasked remark is never worth the model's time then
        }
        $auto = app(Lookup::class)->auto($said);   // a place it watches, or rockets: things it has something on
        if (! $auto['data'] && ! $auto['places'] && ! app(Lookup::class)->relevant($said)) {
            return false;
        }
        Cache::put($key, 1, (int) ($c['chime_every'] ?? 1800));

        return true;
    }

    /**
     * The model's time: a channel may have so many answers a minute and an hour, and so may each person (the owner's people
     * are never limited). Over that, one short note, then silence there (or for them) until the window has passed.
     */
    private function overLimit(array $p, string $messageId, string $author, bool $listed): bool
    {
        $c = config('engine.converse');
        $checks = [];
        if (! $listed) {
            $checks[] = ['author', "author:{$author}", DiscordTurn::where('author_id', $author), $c['author_per_minute'], $c['author_per_hour'], 'You\'ve sent me more than I can answer just now'];
        }
        if ($p['kind'] === 'channel') {
            $checks[] = ['place', "place:{$p['place']}", DiscordTurn::where('place', $p['place']), $c['channel_per_minute'], $c['channel_per_hour'], 'I\'m getting more questions here than I can answer just now'];
        }
        foreach ($checks as [, $key, $base, $perMinute, $perHour, $words]) {
            if (Cache::has("converse:limited:{$key}")) {
                return true;
            }
            $minute = (clone $base)->where('created_at', '>=', now()->subMinute())->count() >= $perMinute;
            $hourOldest = (clone $base)->where('created_at', '>=', now()->subHour())->orderBy('created_at')->limit(1)->value('created_at');
            $hour = (clone $base)->where('created_at', '>=', now()->subHour())->count() >= $perHour;
            if (! $minute && ! $hour) {
                continue;
            }
            $wait = $hour ? max(60, 3600 - (int) now()->diffInSeconds($hourOldest, true)) : 60;
            Cache::put("converse:limited:{$key}", true, $wait);
            $text = "{$words}; I'll be back in ".($wait > 120 ? ceil($wait / 60).' minutes' : 'a minute').'.';
            $p['via'] === 'inbox' ? $this->reply($messageId, $text) : $this->post($p['kind'], $p['target'], $text, $messageId);

            return true;
        }

        return false;
    }

    /** The waiting turns: holding lines, typing, sends to try again, questions waited on too long. */
    public function tend(): void
    {
        $c = config('engine.converse');
        foreach (DiscordTurn::whereIn('status', ['waiting', 'answering', 'unsent'])->orderBy('id')->get() as $t) {
            if ($t->unasked) {
                if ($t->status === 'waiting' && $t->created_at->lte(now()->subMinutes(10))) {
                    $t->update(['status' => 'silent']);   // the moment for a remark has passed
                }
                if ($t->status !== 'unsent') {
                    continue;
                }
            }
            if ($t->status === 'waiting' && $t->created_at->lte(now()->subMinutes($c['give_up']))) {
                $t->update(['status' => 'failed']);
                $this->sayFailed($t, 'Sorry, I couldn\'t get to your question in time. Please ask again.');
            } elseif ($t->status === 'waiting' && ! $t->held && $t->created_at->lte(now()->subSeconds($c['hold_after']))) {
                $this->hold($t);
            } elseif ($t->status === 'answering' && time() - ($this->typedAt[$t->place] ?? 0) >= 8) {
                // "typing…" lasts ten seconds on Discord
                $this->typedAt[$t->place] = time();
                try {
                    $t->via === 'inbox' ? $this->connect->typingFor($t->message_id) : $this->connect->typing($t->kind, $t->target);
                } catch (ConnectError) {
                }
            } elseif ($t->status === 'unsent' && $t->attempts < 3 && $t->updated_at->lte(now()->subMinute())) {
                $this->deliver($t);
            }
        }
    }

    /** One holding line: why the answer will wait. */
    public function hold(DiscordTurn $t): void
    {
        if ($t->held) {
            return;
        }
        $t->update(['held' => true]);
        $b = Broadcast::producing();
        $text = match (true) {
            (bool) $b => "Archon is busy with {$b->spokenName()} and will be back soon.",
            ! Analyst::reachable() => 'Archon\'s language model isn\'t answering just now. Back soon.',
            default => 'Archon is busy and will be back soon.',
        };
        $this->say($t, $text);
    }

    /** Send a finished answer, split at sentences if it is long; in a channel the first part replies to the question. */
    public function deliver(DiscordTurn $t): void
    {
        $t->increment('attempts');
        try {
            foreach (self::split((string) $t->answer) as $i => $part) {
                $t->via === 'inbox' ? $this->connect->reply($t->message_id, $part)
                    : $this->connect->send($t->kind, $t->target, $part, $i === 0 && $t->kind === 'channel' ? $t->message_id : null);
            }
            $t->update(['status' => 'done']);
        } catch (ConnectError $e) {
            $t->update(['status' => $t->attempts >= 3 || in_array($e->reason, ['missing_permissions', 'cannot_dm', 'missing_access'], true) ? 'failed' : 'unsent']);
            $this->refused($t, $e);
        }
    }

    /** A failure said once per place in ten minutes, in plain words (and never a loop of apologies). */
    public function sayFailed(DiscordTurn $t, string $text): void
    {
        if (Cache::add("converse:failsaid:{$t->place}", true, 600)) {
            $this->say($t, $text);
        }
    }

    /** A short line about a turn (holding, failure): a reply when it came from the inbox, else to its place. */
    private function say(DiscordTurn $t, string $text): void
    {
        $t->via === 'inbox' ? $this->reply($t->message_id, $text) : $this->post($t->kind, $t->target, $text, $t->kind === 'channel' ? $t->message_id : null);
    }

    private function reply(string $messageId, string $text): void
    {
        try {
            $this->connect->reply($messageId, $text);
        } catch (ConnectError $e) {
            logger()->warning("converse: could not reply to {$messageId}: {$e->getMessage()}");
        }
    }

    private function post(string $kind, string $target, string $text, ?string $replyTo = null): void
    {
        try {
            $this->connect->send($kind, $target, $text, $replyTo);
        } catch (ConnectError $e) {
            logger()->warning("converse: could not send to {$kind}:{$target}: {$e->getMessage()}");
        }
    }

    /**
     * Discord refused a send. Said in plain words where the owner looks: the log, and Archon's face (a notice), since
     * it cannot be said in the place itself.
     */
    private function refused(DiscordTurn $t, ConnectError $e): void
    {
        logger()->warning("converse: answer to {$t->place} not sent: {$e->getMessage()}");
        if (in_array($e->reason, ['missing_permissions', 'missing_access', 'cannot_dm'], true)) {
            $where = $t->kind === 'dm' ? 'a private message' : 'a Discord channel';
            Notify::send(['kind' => 'condition', 'key' => "discord-refused:{$t->place}", 'level' => 'notice', 'icon' => 'warning',
                'title' => "I could not answer in {$where}", 'text' => Str::limit("Discord says {$e->getMessage()}.", 200), 'ttl' => 86400]);
        }
    }

    // --- helpers -------------------------------------------------------------------------------------------------

    /** Split an answer into messages of at most MAX, at sentence ends (or, failing that, at spaces). */
    public static function split(string $text, int $max = self::MAX): array
    {
        $text = trim($text);
        if (self::units($text) <= $max) {
            return $text === '' ? [] : [$text];
        }
        $pieces = preg_split('/(?<=[.!?…])\s+|\n{2,}/u', $text, -1, PREG_SPLIT_NO_EMPTY);
        $out = [];
        $cur = '';
        foreach ($pieces as $piece) {
            // a single sentence longer than a message: cut at spaces
            while (self::units($piece) > $max) {
                $cut = mb_substr($piece, 0, $max);
                $at = mb_strrpos($cut, ' ');
                $cut = $at > $max / 2 ? mb_substr($cut, 0, $at) : $cut;
                while (self::units($cut) > $max) {
                    $cut = mb_substr($cut, 0, -1);
                }
                if ($cur !== '') {
                    $out[] = $cur;
                    $cur = '';
                }
                $out[] = trim($cut);
                $piece = trim(mb_substr($piece, mb_strlen($cut)));
            }
            $joined = $cur === '' ? $piece : "{$cur} {$piece}";
            if (self::units($joined) <= $max) {
                $cur = $joined;
            } else {
                $out[] = $cur;
                $cur = $piece;
            }
        }
        if ($cur !== '') {
            $out[] = $cur;
        }

        return array_values(array_filter($out, fn ($s) => $s !== ''));
    }

    /** A string's length as JavaScript and Connections count it (UTF-16 units: an emoji is two). */
    public static function units(string $s): int
    {
        return intdiv(strlen(mb_convert_encoding($s, 'UTF-16LE', 'UTF-8')), 2);
    }

    /** A Discord id for a moment (ids are times): "after this" means "from now on". */
    public static function snowflake(?int $ms = null): string
    {
        $ms ??= (int) now()->getTimestampMs();

        return (string) (($ms - 1420070400000) << 22);
    }

    /** Is snowflake $a later than $b? (Compared as numbers in strings: they may be 20 digits.) */
    public static function later(string $a, string $b): bool
    {
        return strlen($a) !== strlen($b) ? strlen($a) > strlen($b) : strcmp($a, $b) > 0;
    }
}
