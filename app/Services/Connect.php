<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * The Discord side of Archon, through Connections (Archon's Discord gateway, docs/ARCHON.md): the newsroom never holds the bot
 * token, only a client token granted `discord-talk`, and Connections refuses any place the owner did not list.
 *
 *   places()                     where Archon may talk: { bot, people, channels: [{ id, via, audience, … }], named }
 *   messages('dm'|'channel', id, after)   new messages there, oldest first
 *   send('dm'|'channel', id, content, replyTo)   one message (at most 2000 characters: split before calling)
 *   typing('dm'|'channel', id)
 *   inbox(after, wait)           with the gateway: what was said to Archon (a long poll)
 *   reply(to, content), typingFor(to)   an answer (or "typing…") to an inbox item, where it came from
 *
 * A refusal throws ConnectError with Connections' own words and its reason (missing_permissions, cannot_dm, …).
 */
class Connect
{
    public function places(): array
    {
        return $this->call('get', '/api/discord/talk/places');
    }

    public function messages(string $kind, string $id, ?string $after = null, int $limit = 50): array
    {
        return $this->call('get', $this->path($kind, $id).'/messages', array_filter(['after' => $after, 'limit' => $limit]))['items'] ?? [];
    }

    public function send(string $kind, string $id, string $content, ?string $replyTo = null): array
    {
        return $this->call('post', $this->path($kind, $id).'/messages', array_filter(['content' => $content, 'reply_to' => $replyTo]));
    }

    public function typing(string $kind, string $id): void
    {
        $this->call('post', $this->path($kind, $id).'/typing', []);
    }

    /**
     * What the gateway heard that is for Archon, after the cursor: a long poll (Connections answers when something
     * comes, or after $wait seconds). → { items, cursor, epoch, gateway: { up } }
     */
    public function inbox(int $after, int $wait = 25): array
    {
        return $this->call('get', '/api/discord/talk/inbox', ['after' => $after, 'wait' => $wait, 'limit' => 50], $wait + 10);
    }

    /** An answer to an inbox item, sent where it came from as a reply to it. */
    public function reply(string $to, string $content): array
    {
        return $this->call('post', '/api/discord/talk/reply', ['to' => $to, 'content' => $content]);
    }

    /** "typing…" where an inbox item came from. */
    public function typingFor(string $to): void
    {
        $this->call('post', '/api/discord/talk/typing', ['to' => $to]);
    }

    private function path(string $kind, string $id): string
    {
        if (! preg_match('/^\d{17,20}$/', $id)) {
            throw new RuntimeException('not a Discord id');
        }

        return $kind === 'dm' ? "/api/discord/dm/{$id}" : "/api/discord/talk/channels/{$id}";
    }

    private function call(string $method, string $path, array $data = [], int $timeout = 20): array
    {
        $c = config('engine.converse');
        $http = Http::baseUrl(rtrim((string) $c['connect_url'], '/'))->withToken((string) $c['connect_token'])->acceptJson()->timeout($timeout)->connectTimeout(5);
        try {
            $res = $method === 'get' ? $http->get($path, $data) : $http->asJson()->post($path, (object) $data);
        } catch (\Throwable $e) {
            throw new ConnectError('Connections did not answer ('.class_basename($e).')', 0, 'unreachable');
        }
        if ($res->failed()) {
            throw new ConnectError((string) ($res->json('error') ?? 'Connections answered '.$res->status()), $res->status(), $res->json('reason'), (int) $res->json('retry_after'));
        }

        return $res->json() ?? [];
    }
}
