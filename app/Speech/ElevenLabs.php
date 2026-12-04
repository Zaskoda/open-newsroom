<?php

namespace App\Speech;

use Illuminate\Support\Facades\Http;

/** ElevenLabs (hosted): a voice id per cast voice (config newsroom.speech.elevenlabs.voices). */
class ElevenLabs
{
    public function speak(string $text, string $voice, ?int $speaker, float $speed): array
    {
        $c = config('newsroom.speech.elevenlabs');
        $res = Http::timeout(180)->withHeaders(['xi-api-key' => (string) $c['key']])
            ->post("https://api.elevenlabs.io/v1/text-to-speech/{$voice}?output_format=mp3_44100_128", [
                'text' => $text, 'model_id' => $c['model'] ?? 'eleven_multilingual_v2',
                'voice_settings' => ['speed' => max(0.7, min(1.2, $speed))],
            ])->throw();

        return [$res->body(), Mp3::seconds($res->body())];
    }
}
