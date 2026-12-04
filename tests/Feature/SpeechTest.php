<?php

use App\Speech\Mp3;
use App\Speech\OpenAiSpeech;
use App\Speech\Speech;
use App\Services\Narrator;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

// Speech providers (App\Speech): a chain tried in order, the cast's voice keys turned into each provider's voices

/** $n MPEG-1 layer III frames at 128 kbps, 44.1 kHz: 417 bytes and 1152 samples each. */
function fakeMp3(int $n): string
{
    return str_repeat(pack('N', 0xFFFB9064).str_repeat("\0", 413), $n);
}

beforeEach(function () {
    config(['newsroom.speech.openai.url' => 'http://speech.test', 'newsroom.speech.studio.url' => 'http://studio.test', 'newsroom.speech.openai.key' => null]);
});

it('times an MP3 from its frames', function () {
    expect(Mp3::seconds(fakeMp3(100)))->toBe(round(100 * 1152 / 44100, 2))
        ->and(Mp3::seconds('ID3'.pack('C*', 4, 0, 0, 0, 0, 0, 10).str_repeat('x', 10).fakeMp3(10)))->toBe(round(10 * 1152 / 44100, 2))
        ->and(Mp3::isAudio(fakeMp3(1)))->toBeTrue()->and(Mp3::isAudio('<html>'))->toBeFalse();
});

it('turns the cast\'s Kokoro keys into Kokoro-FastAPI names, blends included', function () {
    expect(OpenAiSpeech::kokoroName('kokoro-af_heart'))->toBe('af_heart')
        ->and(OpenAiSpeech::kokoroName('kokoro-bf_emma-2--bf_alice-1'))->toBe('bf_emma(2)+bf_alice(1)')
        ->and(OpenAiSpeech::kokoroName('en_US-lessac-medium'))->toBeNull();
});

it('picks each provider\'s voice: its map, then Kokoro names, then its default', function () {
    config(['newsroom.speech.openai.voices' => ['kokoro-am_adam' => 'onyx'], 'newsroom.speech.elevenlabs.voices' => ['kokoro-af_heart' => 'EXAVITQu4vr4xnSDxMaL'],
        'newsroom.speech.elevenlabs.default_voice' => 'deflt']);
    expect(Speech::voiceFor('openai', 'kokoro-am_adam'))->toBe('onyx')
        ->and(Speech::voiceFor('openai', 'kokoro-af_bella'))->toBe('af_bella')
        ->and(Speech::voiceFor('openai', 'piper-p240'))->toBe('af_heart')
        ->and(Speech::voiceFor('studio', 'kokoro-af_bella'))->toBe('kokoro-af_bella')
        ->and(Speech::voiceFor('elevenlabs', 'kokoro-af_heart'))->toBe('EXAVITQu4vr4xnSDxMaL')
        ->and(Speech::voiceFor('elevenlabs', 'kokoro-am_adam'))->toBe('deflt');
});

it('speaks through an OpenAI-compatible speech server', function () {
    config(['newsroom.speech.providers' => ['openai']]);
    Http::fake(['speech.test/v1/audio/speech' => Http::response(fakeMp3(50))]);
    [$mp3, $secs] = app(Narrator::class)->speak('Hello.', 'kokoro-bf_emma-2--bf_alice-1', null, 0.95);
    expect($secs)->toBe(round(50 * 1152 / 44100, 2))->and(strlen($mp3))->toBe(50 * 417);
    Http::assertSent(fn (Request $q) => $q['voice'] === 'bf_emma(2)+bf_alice(1)' && $q['input'] === 'Hello.' && $q['model'] === 'kokoro' && $q['response_format'] === 'mp3');
});

it('falls through the chain to the next provider', function () {
    config(['newsroom.speech.providers' => ['openai', 'studio']]);
    Http::fake(['speech.test/*' => Http::response('down', 503), 'studio.test/api/tts' => Http::response(fakeMp3(10), 200, ['X-Audio-Seconds' => '0.26'])]);
    [, $secs, $who] = app(Speech::class)->say('Hi.', 'kokoro-af_heart', null, 1.0);
    expect($who)->toBe('studio')->and($secs)->toBe(0.26);
    Http::assertSent(fn (Request $q) => str_contains($q->url(), 'studio.test') && $q['voice'] === 'kokoro-af_heart');
});

it('has no voice when every provider fails or none is set: the caller shows captions', function () {
    config(['newsroom.speech.providers' => ['openai']]);
    Http::fake(['speech.test/*' => Http::response('<html>not audio</html>')]);
    expect(fn () => app(Speech::class)->say('Hi.', 'kokoro-af_heart', null, 1.0))->toThrow(RuntimeException::class, 'openai:');
    config(['newsroom.speech.providers' => []]);
    expect(fn () => app(Speech::class)->say('Hi.', 'kokoro-af_heart', null, 1.0))->toThrow(RuntimeException::class, 'captions only');
});

it('keeps a pack on its voice studio; the engine starts with an OpenAI-compatible server', function () {
    expect(config('newsroom.speech.providers'))->toBe(['studio']);
    $engine = require base_path('config/newsroom.php');
    expect($engine['speech']['providers'])->toBe(['openai']);
});
