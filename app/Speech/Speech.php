<?php

namespace App\Speech;

use RuntimeException;
use Throwable;

/**
 * Who speaks a line: the providers in config newsroom.speech.providers, tried in order (a fallback chain); none, or
 * all failing, and the caller shows captions instead. The cast keeps one voice key each (Support\Cast, e.g.
 * `kokoro-af_heart`); each provider turns it into its own voice: its `voices` map first (cast key → provider voice),
 * then Kokoro's names on an OpenAI-compatible server (Kokoro-FastAPI), then its `default_voice`.
 */
class Speech
{
    public const PROVIDERS = ['studio' => Studio::class, 'openai' => OpenAiSpeech::class, 'elevenlabs' => ElevenLabs::class];

    /** @return array{0: string, 1: float, 2: string} MP3 bytes, seconds, the provider that spoke */
    public function say(string $text, string $voice, ?int $speaker, float $speed): array
    {
        $errors = [];
        foreach ((array) config('newsroom.speech.providers', []) as $p) {
            if (! isset(self::PROVIDERS[$p])) {
                continue;
            }
            try {
                [$mp3, $secs] = app(self::PROVIDERS[$p])->speak($text, self::voiceFor($p, $voice), $speaker, $speed);

                return [$mp3, $secs, $p];
            } catch (Throwable $e) {
                $errors[] = "{$p}: ".mb_strimwidth($e->getMessage(), 0, 160);
            }
        }

        throw new RuntimeException($errors ? 'no voice: '.implode('; ', $errors) : 'no speech provider configured (captions only)');
    }

    public static function voiceFor(string $provider, string $voice): string
    {
        return config("newsroom.speech.{$provider}.voices.{$voice}")
            ?? ($provider === 'studio' ? $voice : null)
            ?? ($provider === 'openai' ? OpenAiSpeech::kokoroName($voice) : null)
            ?? (string) config("newsroom.speech.{$provider}.default_voice", $voice);
    }
}
