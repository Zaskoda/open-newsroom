<?php

use App\Llm\Anthropic;
use App\Llm\Router;
use App\Services\Analyst;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

// newsroom.llm.driver = direct: the engine calls the model itself (App\Llm), no analyst service

beforeEach(function () {
    config(['newsroom.llm.driver' => 'direct', 'newsroom.llm.openai.url' => 'http://models.test', 'newsroom.llm.openai.key' => null,
        'newsroom.llm.openai.model' => 'qwen', 'newsroom.llm.fallback_model' => 'qwen', 'newsroom.llm.openai.extra' => ['chat_template_kwargs' => ['enable_thinking' => false]],
        'newsroom.llm.anthropic.key' => null, 'newsroom.llm.tasks' => ['default' => ['provider' => 'openai', 'model' => 'qwen']]]);
    Http::fake(['models.test/v1/chat/completions' => Http::response(['choices' => [['message' => ['content' => " An answer. "]]], 'usage' => ['prompt_tokens' => 12, 'completion_tokens' => 3]])]);
});

it('asks an OpenAI-compatible server, with the schema and the server\'s own switches', function () {
    $r = app(Analyst::class)->ask('stories.write', 'Be brief.', 'What happened?', 200, ['type' => 'object', 'properties' => ['a' => ['type' => 'string']]]);

    expect($r['content'])->toBe('An answer.')->and($r['provider'])->toBe('openai')->and($r['model'])->toBe('qwen')
        ->and($r['tokens_in'])->toBe(12)->and(app(Analyst::class)->lastModel ?? $r['model'])->toBe('qwen');
    Http::assertSent(function (Request $q) {
        return $q->url() === 'http://models.test/v1/chat/completions' && $q['model'] === 'qwen' && $q['max_tokens'] === 200
            && $q['messages'][0]['role'] === 'system' && $q['response_format']['type'] === 'json_schema'
            && $q['chat_template_kwargs'] === ['enable_thinking' => false] && ! $q->hasHeader('Authorization');
    });
});

it('sends a key to a hosted server', function () {
    config(['newsroom.llm.openai.key' => 'sk-test']);
    app(Analyst::class)->ask('ask', 's', 'u');
    Http::assertSent(fn (Request $q) => $q->header('Authorization') === ['Bearer sk-test']);
});

it('routes a task by its name, falling back to its family and then the default', function () {
    config(['newsroom.llm.tasks' => ['default' => ['provider' => 'openai', 'model' => 'qwen'], 'stories' => ['provider' => 'anthropic', 'model' => 'claude-sonnet-5-5', 'effort' => 'low']]]);
    expect(Router::routeFor('stories.write')['provider'])->toBe('anthropic')
        ->and(Router::routeFor('stories.write')['model'])->toBe('claude-sonnet-5-5')
        ->and(Router::routeFor('broadcast.write')['model'])->toBe('qwen');
});

it('gives a Claude task to the model server when there is no key', function () {
    config(['newsroom.llm.tasks' => ['default' => ['provider' => 'anthropic', 'model' => 'claude-opus-5-5']]]);
    $r = app(Analyst::class)->ask('broadcast.write', 's', 'u');
    expect($r['provider'])->toBe('openai')->and($r['note'])->toBe('no Anthropic key');
});

it('falls back to the model server when Claude fails', function () {
    config(['newsroom.llm.tasks' => ['default' => ['provider' => 'anthropic', 'model' => 'claude-opus-5-5']]]);
    $this->mock(Anthropic::class, function ($m) {
        $m->shouldReceive('available')->andReturn(true);
        $m->shouldReceive('complete')->andThrow(new RuntimeException('Claude declined: cyber'));
    });
    $r = app(Analyst::class)->ask('broadcast.write', 's', 'u');
    expect($r['provider'])->toBe('openai')->and($r['content'])->toBe('An answer.')->and($r['note'])->toContain('Claude declined');
});

it('uses Claude when it answers', function () {
    config(['newsroom.llm.tasks' => ['default' => ['provider' => 'anthropic', 'model' => 'claude-opus-5-5', 'effort' => 'high']]]);
    $this->mock(Anthropic::class, function ($m) {
        $m->shouldReceive('available')->andReturn(true);
        $m->shouldReceive('complete')->withArgs(fn ($model, $sys, $user, $max, $schema, $effort) => $model === 'claude-opus-5-5' && $effort === 'high')
            ->andReturn(['content' => 'From Claude.', 'tokens_in' => 5, 'tokens_out' => 2]);
    });
    expect(app(Analyst::class)->ask('x', 's', 'u'))->toMatchArray(['content' => 'From Claude.', 'provider' => 'anthropic', 'model' => 'claude-opus-5-5']);
});

it('has no memory or claims without an analyst, and says where routing lives', function () {
    $a = app(Analyst::class);
    expect($a->memories('daily'))->toBe([])->and($a->memory('daily', 'x'))->toBeNull()->and($a->claims())->toBe([])
        ->and($a->trackClaims([['id' => 1]])['skipped'])->toBe(1)->and($a->live())->toBeNull();
    $a->remember('daily', 'x', 'y');   // nothing happens, nothing breaks
    expect(fn () => $a->setRouting([]))->toThrow(RuntimeException::class, 'newsroom.llm.tasks');
});

it('makes a schema strict for Claude\'s structured outputs', function () {
    $s = Anthropic::strict(['type' => 'object', 'properties' => ['xs' => ['type' => 'array', 'minItems' => 1, 'items' => ['type' => 'object', 'properties' => []]]]]);
    expect($s['additionalProperties'])->toBeFalse()->and($s['properties']['xs'])->not->toHaveKey('minItems')
        ->and($s['properties']['xs']['items']['additionalProperties'])->toBeFalse();
});
