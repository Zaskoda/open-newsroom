<?php

namespace App\Llm;

use Throwable;

/**
 * The engine's own model calls (newsroom.llm.driver = direct): which provider and model answers a task, from
 * config newsroom.llm.tasks ("stories.write" falls back to "stories", then "default"); Claude falling back to the
 * other provider when it fails or has no key, so a task never gets nothing. Ported from the analyst's router.
 * Answers in the analyst's shape: content, model, provider, seconds, tokens_in, tokens_out, note.
 */
class Router
{
    public function __construct(private OpenAiCompatible $openai, private Anthropic $anthropic) {}

    public static function routeFor(string $task): array
    {
        $tasks = (array) config('newsroom.llm.tasks', []);
        while (! isset($tasks[$task]) && str_contains($task, '.')) {
            $task = substr($task, 0, strrpos($task, '.'));
        }

        return ($tasks[$task] ?? $tasks['default'] ?? []) + ['provider' => 'openai', 'model' => config('newsroom.llm.openai.model'), 'effort' => 'medium'];
    }

    /** $model: a model chosen by the caller (the gears' local model), for the OpenAI-compatible server only. */
    public function complete(string $task, string $system, string $user, int $maxTokens, ?array $schema, float $temperature, ?string $model = null): array
    {
        $route = $model ? ['provider' => 'openai', 'model' => $model, 'effort' => null, 'note' => 'model chosen by the engine'] : self::routeFor($task);
        if ($route['provider'] === 'anthropic' && ! $this->anthropic->available()) {
            $route = self::fallback('no Anthropic key');
        }
        try {
            return $this->run($route, $system, $user, $maxTokens, $schema, $temperature);
        } catch (Throwable $e) {
            if ($route['provider'] !== 'anthropic') {
                throw $e;
            }

            return $this->run(self::fallback('fallback after Claude error: '.mb_strimwidth($e->getMessage(), 0, 200)), $system, $user, $maxTokens, $schema, $temperature);
        }
    }

    private static function fallback(string $note): array
    {
        return ['provider' => 'openai', 'model' => config('newsroom.llm.fallback_model') ?: config('newsroom.llm.openai.model'), 'effort' => null, 'note' => $note];
    }

    private function run(array $route, string $system, string $user, int $maxTokens, ?array $schema, float $temperature): array
    {
        $t0 = microtime(true);
        $r = $route['provider'] === 'anthropic'
            ? $this->anthropic->complete($route['model'], $system, $user, $maxTokens, $schema, $route['effort'] ?? 'medium')
            : $this->openai->complete((string) $route['model'], $system, $user, $maxTokens, $schema, $temperature);

        return $r + ['provider' => $route['provider'], 'model' => $route['model'], 'seconds' => round(microtime(true) - $t0, 1), 'note' => $route['note'] ?? null];
    }
}
