<?php

use App\Support\Notify;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

// Notices (Support\Notify): POSTed to a webhook when one is set, never an error when it is down

it('sends nothing without a listener', function () {
    config(['newsroom.notify.url' => null]);
    Http::fake();
    Notify::ready('The tour');
    Http::assertNothingSent();
});

it('posts a notice to the listener, with its source and token', function () {
    config(['newsroom.notify' => ['url' => 'http://listener.test/hook', 'token' => 'tok', 'source' => 'newsroom', 'analyst_key' => 'analyst']]);
    Http::fake(['listener.test/*' => Http::response(['ok' => true])]);
    Notify::failed('The evening edition', 'no voice');
    Http::assertSent(fn (Request $q) => $q->url() === 'http://listener.test/hook' && $q['source'] === 'newsroom' && $q['level'] === 'important'
        && $q['title'] === 'The evening edition failed' && $q->header('Authorization') === ['Bearer tok']);
});

it('tells what the analyst is doing under the configured key, and never fails when the listener is down', function () {
    config(['newsroom.notify' => ['url' => 'http://listener.test/hook', 'token' => null, 'source' => 'my-newsroom', 'analyst_key' => 'brain']]);
    Cache::flush();
    Http::fake(['listener.test/*' => Http::response('down', 503)]);
    Notify::analyst('Writing the evening edition');
    Http::assertSent(fn (Request $q) => $q['key'] === 'brain' && $q['kind'] === 'condition' && $q['title'] === 'Writing the evening edition');
});

it('says a voice by meaning, in the receiver\'s own names when the pack maps them', function () {
    config(['newsroom.notify' => ['url' => 'http://listener.test/hook', 'token' => null, 'source' => 'newsroom', 'analyst_key' => 'analyst', 'voices' => []]]);
    Http::fake(['listener.test/*' => Http::response(['ok' => true])]);
    Notify::failed('The evening edition', 'no voice');
    Http::assertSent(fn (Request $q) => $q['voice'] === 'alert');

    config(['newsroom.notify.voices' => ['alert' => 'siren', 'calm' => 'chime']]);
    Notify::failed('The evening edition', 'no voice');
    Http::assertSent(fn (Request $q) => $q['voice'] === 'siren');
});
