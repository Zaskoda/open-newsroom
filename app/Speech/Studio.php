<?php

namespace App\Speech;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * A voice studio (a small TTS service): POST {url}/api/tts {text, voice, speed, speaker} → MP3 with its length in
 * X-Audio-Seconds; it holds Kokoro and Piper and blends, and takes the cast's voice keys as they are.
 */
class Studio
{
    public function speak(string $text, string $voice, ?int $speaker, float $speed): array
    {
        $url = rtrim((string) (config('newsroom.speech.studio.url') ?: config('engine.narration.tts_url')), '/');
        $res = Http::timeout(180)->post("{$url}/api/tts", ['text' => $text, 'voice' => $voice, 'speed' => $speed, 'speaker' => $speaker])->throw();
        if (! Mp3::isAudio($res->body())) {
            throw new RuntimeException('the voice studio did not return audio');
        }

        return [$res->body(), (float) $res->header('X-Audio-Seconds') ?: Mp3::seconds($res->body())];
    }
}
