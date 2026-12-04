<?php

namespace App\Llm;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Any server that speaks OpenAI's chat completions (POST {url}/v1/chat/completions): llama.cpp, Ollama, vLLM,
 * LM Studio, LocalAI, OpenRouter, OpenAI itself. A key is sent only when set. `extra` is merged into every request
 * body, for a server's own switches (llama.cpp: chat_template_kwargs.enable_thinking false; see config/newsroom.php).
 */
class OpenAiCompatible
{
    public function complete(string $model, string $system, string $user, int $maxTokens, ?array $schema, float $temperature): array
    {
        $c = config('newsroom.llm.openai');
        $http = Http::timeout((int) ($c['timeout'] ?? 900))->acceptJson();
        if (! empty($c['key'])) {
            $http = $http->withToken((string) $c['key']);
        }
        $res = $http->post(rtrim((string) $c['url'], '/').'/v1/chat/completions', array_merge([
            'model' => $model,
            'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $user]],
            'max_tokens' => $maxTokens,
            'temperature' => $temperature,
        ], $schema ? ['response_format' => ['type' => 'json_schema', 'json_schema' => ['name' => 'out', 'schema' => $schema]]] : [], (array) ($c['extra'] ?? [])));
        if ($res->failed()) {
            throw new RuntimeException('model server: '.($res->json('error.message') ?? $res->status()));
        }

        return ['content' => trim((string) $res->json('choices.0.message.content')), 'tokens_in' => $res->json('usage.prompt_tokens'),
            'tokens_out' => $res->json('usage.completion_tokens')];
    }
}
