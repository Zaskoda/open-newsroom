# Model providers

Open Newsroom writes its stories, checks and editions with a language model. It calls the model itself
(`config/newsroom.php`, `llm`; code in `app/Llm`), or hands every call to a separate analyst service.

## Any OpenAI-compatible server (the default)

Anything that answers `POST /v1/chat/completions`: llama.cpp, Ollama, vLLM, LM Studio, LocalAI, OpenRouter, OpenAI.

```env
NEWSROOM_LLM=direct
NEWSROOM_LLM_URL=http://127.0.0.1:8080      # without /v1. Ollama: http://127.0.0.1:11434
NEWSROOM_LLM_MODEL=qwen9b                   # the name the server knows the model by
NEWSROOM_LLM_KEY=                           # only for hosted servers (OpenAI, OpenRouter)
```

Structured answers use `response_format: json_schema`; servers without it still work when the model follows the
prompt. A server's own switches go in `llm.openai.extra`, merged into every request. With llama.cpp and a thinking
model, thinking is slow for this work; turn it off:

```php
'extra' => ['chat_template_kwargs' => ['enable_thinking' => false], 'reasoning_effort' => 'none'],
```

## Claude

```env
ANTHROPIC_API_KEY=sk-ant-…
```

and route the tasks you want to Claude in `llm.tasks` (a pack can set these too):

```php
'tasks' => [
    'default'   => ['provider' => 'openai', 'model' => 'qwen9b'],
    'broadcast' => ['provider' => 'anthropic', 'model' => 'claude-opus-5-5', 'effort' => 'medium'],
    'stories'   => ['provider' => 'anthropic', 'model' => 'claude-sonnet-5-5', 'effort' => 'low'],
],
```

A task name falls back by family: `stories.write` → `stories` → `default`. Claude runs through the official
Anthropic PHP SDK with adaptive thinking; `effort` sets its depth. If Claude fails, declines or has no key, the task
goes to `fallback_model` on the OpenAI-compatible server, so a task never gets nothing.

Claude alone (no local server): route `default` to Claude as well.

## The tasks

The names the engine asks with (the same as the analyst's): `situation.triage`, `situation.write`, `translate`,
`summary`, `claims.track`, `ask`, `narration`, `facts.card`, `stories.write`, `stories.same`, `stories.scope`,
`stories.bears`, `broadcast.write`, `earth.note`, `daily.storylines`, `daily.notes`, `daily.summary`.

## The analyst service

`NEWSROOM_LLM=analyst` hands every call to an analyst service (`config/engine.php`, `analyst.url`, `token`),
which keeps its own routing page, call log, memory (daily notes) and claim tracking. With
`direct`, memory and claim tracking are off for now (they return nothing); they move into the engine later.

## Checked

2026-12-03: `direct` against llama.cpp (qwen9b, a JSON schema): a valid answer in 5 s. Claude through
`direct` is covered by tests with the SDK stubbed; the same provider code has run in the analyst since November.
