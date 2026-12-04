<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Client for the ANALYST service: the only place that talks to language
 * models, and the keeper of its own memory (daily reference notes; claims later).
 *
 * The engine names a TASK ("situation.triage", "daily.notes"…); the analyst decides which
 * provider/model answers it (local Qwen, Gemma… or Claude), as set on the admin page.
 * Calls can take minutes on the local models: use from queued jobs only.
 *
 * With config newsroom.llm.driver = `direct` (the engine's default) there is no analyst: ask() goes to App\Llm\Router
 * (an OpenAI-compatible server and/or Claude, routed per task by config), and memory and claims are off (empty).
 */
class Analyst
{
    /** The queue of the job making calls (set by Jobs\Middleware\Fresh): the gears pick the model by it. */
    public static ?string $queue = null;

    /** Model that answered the most recent ask() — for "written by …" labels. */
    public ?string $lastModel = null;

    /** @return array{content: string, model: string, provider: string, seconds: float, tokens_in: ?int, tokens_out: ?int, note: ?string} */
    /** Appended to every system prompt while set (the overnight Broadcast asks for a calmer voice this way). */
    public ?string $tone = null;

    public function ask(string $task, string $system, string $user, ?int $maxTokens = null, ?array $schema = null, float $temperature = 0.3): array
    {
        if ($this->tone) {
            $system .= ' '.$this->tone;
        }
        // the writing tasks share one house style, kept in one place (config engine.house_style)
        if (in_array($task, config('engine.house_style.tasks', []), true)) {
            $system .= ' '.config('engine.house_style.rules');
        }
        if (self::direct()) {
            $r = app(\App\Llm\Router::class)->complete($task, $system, $user, $maxTokens ?? 400, $schema, $temperature, \App\Support\Gears::modelFor($task, self::$queue));
            $this->lastModel = $r['model'];

            return $r;
        }
        $res = $this->http(config('engine.analyst.timeout'))->post('/api/complete', array_filter([
            'task' => $task, 'system' => $system, 'user' => $user, 'max_tokens' => $maxTokens ?? 400,
            'schema' => $schema, 'temperature' => $temperature,
            'model' => \App\Support\Gears::modelFor($task, self::$queue),   // null in gear 1: the task's own route
        ], fn ($v) => $v !== null));
        if ($res->failed()) {
            throw new RuntimeException("analyst {$task}: ".($res->json('error') ?? $res->status()));
        }
        $this->lastModel = $res->json('model');

        return $res->json();
    }

    /** Ask the analyst to trim its own history (call log, bake-off results, old claim mentions). */
    public function prune(): array
    {
        if (self::direct()) {
            return [];
        }

        return $this->http(60)->post('/api/prune')->throw()->json('deleted', []);
    }

    /** What the model is doing right now (or did last): task, input, text so far, progress, recent calls. */
    public function live(): ?array
    {
        if (self::direct()) {
            return null;
        }
        try {
            return $this->http(5)->get('/api/live')->throw()->json();
        } catch (\Throwable) {
            return null;   // analyst unreachable
        }
    }

    /** Memories of one kind, newest key first. $query: since, before, limit. */
    public function memories(string $kind, array $query = []): array
    {
        if (self::direct()) {
            return [];
        }

        return $this->http(15)->get('/api/memory', ['kind' => $kind] + $query)->throw()->json();
    }

    public function memory(string $kind, string $key): ?array
    {
        if (self::direct()) {
            return null;
        }
        $res = $this->http(15)->get("/api/memory/{$kind}/{$key}");

        return $res->ok() ? $res->json() : null;
    }

    public function remember(string $kind, string $key, string $content, array $meta = []): void
    {
        if (self::direct()) {
            return;
        }
        $this->http(15)->put("/api/memory/{$kind}/{$key}", ['content' => $content, 'meta' => $meta])->throw();
    }

    /** Hand new items to the analyst's claim memory. @return array{new: array, resurfaced: array, mentions: int, skipped: int} */
    public function trackClaims(array $items): array
    {
        if (self::direct()) {
            return ['new' => [], 'resurfaced' => [], 'mentions' => 0, 'skipped' => count($items)];
        }
        $res = $this->http(config('engine.analyst.timeout'))->post('/api/claims/track', ['items' => $items]);
        if ($res->failed()) {
            throw new RuntimeException('analyst claims: '.($res->json('error') ?? $res->status()));
        }

        return $res->json();
    }

    /** Recently seen claims with their mention history ([] if the analyst is unreachable). */
    public function claims(int $limit = 60): array
    {
        if (self::direct()) {
            return [];
        }
        try {
            return $this->http(15)->get('/api/claims', ['limit' => $limit])->throw()->json();
        } catch (\Throwable) {
            return [];
        }
    }

    /** Providers, models, routing, recent calls, spend — or null if the analyst is unreachable. */
    /**
     * Is the analyst answering? Checked at most once a minute (a failed check is also remembered
     * for a minute), so model jobs can be skipped quickly when it's down instead of hanging.
     */
    public static function reachable(): bool
    {
        return \Illuminate\Support\Facades\Cache::remember('analyst_reachable', 60, function () {
            if (self::direct()) {   // the model server answers its model list (Claude alone: a key is enough)
                $url = rtrim((string) config('newsroom.llm.openai.url'), '/');
                try {
                    $http = Http::timeout(5);
                    if ($key = config('newsroom.llm.openai.key')) {
                        $http = $http->withToken((string) $key);
                    }

                    return $http->get("{$url}/v1/models")->successful() || ((bool) config('newsroom.llm.anthropic.key') && self::allClaude());
                } catch (\Throwable) {
                    return (bool) config('newsroom.llm.anthropic.key') && self::allClaude();
                }
            }
            try {
                return Http::timeout(5)->get(rtrim(config('engine.analyst.url'), '/').'/up')->successful();
            } catch (\Throwable) {
                return false;
            }
        });
    }

    public function status(): ?array
    {
        if (self::direct()) {
            return null;
        }
        try {
            return $this->http(8)->get('/api/status')->throw()->json();
        } catch (\Throwable) {
            return null;
        }
    }

    public function setRouting(array $routing): array
    {
        if (self::direct()) {
            throw new RuntimeException('The engine calls the model itself: its routing is config newsroom.llm.tasks.');
        }

        return $this->http(15)->put('/api/routing', ['routing' => $routing])->throw()->json('routing');
    }

    /** No analyst service: the engine calls the model itself (config newsroom.llm.driver). */
    public static function direct(): bool
    {
        return config('newsroom.llm.driver', 'direct') === 'direct';
    }

    /** Every task routed to Claude (so no model server is needed). */
    private static function allClaude(): bool
    {
        return collect((array) config('newsroom.llm.tasks', []))->every(fn ($r) => ($r['provider'] ?? 'openai') === 'anthropic');
    }

    private function http(int $timeout)
    {
        $c = config('engine.analyst');

        return Http::baseUrl(rtrim($c['url'], '/'))->withToken((string) $c['token'])->acceptJson()->timeout($timeout);
    }
}
