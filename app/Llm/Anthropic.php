<?php

namespace App\Llm;

use Anthropic\Client;
use RuntimeException;

/**
 * Claude, through the official Anthropic PHP SDK (ported from the analyst, where it runs in production).
 * Adaptive thinking, depth set by `effort`; max_tokens generous because thinking counts toward it; no temperature
 * (current models reject it). A refusal is raised as an error, so the router falls back to the other provider.
 */
class Anthropic
{
    public function available(): bool
    {
        return (bool) config('newsroom.llm.anthropic.key');
    }

    public function complete(string $model, string $system, string $user, int $maxTokens, ?array $schema, string $effort): array
    {
        $client = new Client(apiKey: config('newsroom.llm.anthropic.key'), requestOptions: ['timeout' => (int) config('newsroom.llm.anthropic.timeout', 600)]);
        $outputConfig = ['effort' => $effort];
        if ($schema) {
            $outputConfig['format'] = ['type' => 'json_schema', 'schema' => self::strict($schema)];
        }
        $message = $client->messages->create(
            model: $model,
            maxTokens: max(16000, $maxTokens * 4),   // room for thinking; the prompt still asks for short answers
            system: $system,
            messages: [['role' => 'user', 'content' => $user]],
            thinking: ['type' => 'adaptive'],
            outputConfig: $outputConfig,
        );
        if ($message->stopReason === 'refusal') {
            throw new RuntimeException('Claude declined: '.($message->stopDetails?->category ?? 'no category'));
        }
        $text = '';
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $text .= $block->text;
            }
        }

        return ['content' => trim($text), 'tokens_in' => $message->usage->inputTokens, 'tokens_out' => $message->usage->outputTokens];
    }

    /** Structured outputs need additionalProperties:false on every object, and take no item counts. */
    public static function strict(array $s): array
    {
        if (($s['type'] ?? null) === 'object') {
            $s['additionalProperties'] = false;
            foreach ($s['properties'] ?? [] as $k => $p) {
                $s['properties'][$k] = self::strict($p);
            }
        }
        if (isset($s['items']) && is_array($s['items'])) {
            $s['items'] = self::strict($s['items']);
        }
        unset($s['minItems'], $s['maxItems']);   // the prompt states the limits

        return $s;
    }
}
