<?php

use App\Services\Narrator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

it('maps Kokoro-FastAPI voices to the cast keys, grouped by accent', function () {
    $v = Narrator::kokoroVoices([['id' => 'af_heart'], ['id' => 'bm_daniel'], 'em_alex', ['id' => 'not a voice']]);

    expect(array_column($v, 'id'))->toBe(['kokoro-af_heart', 'kokoro-bm_daniel', 'kokoro-em_alex'])
        ->and($v[0])->toMatchArray(['accent' => 'American', 'name' => 'Heart'])
        ->and($v[1]['accent'])->toBe('British')
        ->and($v[2]['speakers'])->toBe([['id' => 0, 'name' => 'male']]);
});

it('lists the speech server\'s voices when no voice studio is set', function () {
    config(['engine.narration.tts_url' => null, 'newsroom.speech.providers' => ['openai'], 'newsroom.speech.openai.url' => 'http://tts.test']);
    Cache::forget('narration_voices');
    Http::fake(['tts.test/v1/audio/voices' => Http::response(['voices' => [['id' => 'af_bella']]])]);

    expect(array_column(Narrator::availableVoices(), 'id'))->toBe(['kokoro-af_bella']);
});
