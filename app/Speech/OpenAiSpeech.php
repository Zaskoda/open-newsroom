<?php

namespace App\Speech;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Any server with OpenAI's speech endpoint (POST {url}/v1/audio/speech): Kokoro-FastAPI, LocalAI, OpenAI. */
class OpenAiSpeech
{
    public function speak(string $text, string $voice, ?int $speaker, float $speed): array
    {
        $c = config('newsroom.speech.openai');
        $http = Http::timeout(180);
        if (! empty($c['key'])) {
            $http = $http->withToken((string) $c['key']);
        }
        $res = $http->post(rtrim((string) $c['url'], '/').'/v1/audio/speech', [
            'model' => $c['model'] ?? 'kokoro', 'input' => $text, 'voice' => $voice, 'speed' => $speed, 'response_format' => 'mp3',
        ])->throw();
        if (! Mp3::isAudio($res->body())) {
            throw new RuntimeException('the speech server did not return MP3');
        }

        return [$res->body(), Mp3::seconds($res->body())];
    }

    /**
     * The cast's Kokoro voice keys in Kokoro-FastAPI's names: `kokoro-af_heart` → `af_heart`, and a blend
     * `kokoro-bf_emma-2--bf_alice-1` → `bf_emma(2)+bf_alice(1)`. Anything else: null (the provider's default voice).
     */
    public static function kokoroName(string $key): ?string
    {
        if (! str_starts_with($key, 'kokoro-')) {
            return null;
        }
        $parts = explode('--', substr($key, 7));
        if (count($parts) === 1) {
            return $parts[0];
        }

        return implode('+', array_map(fn ($p) => preg_match('/^(.+)-(\d+)$/', $p, $m) ? "{$m[1]}({$m[2]})" : $p, $parts));
    }
}
