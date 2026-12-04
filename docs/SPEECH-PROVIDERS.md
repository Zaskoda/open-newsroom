# Speech providers

The cast's voices come from speech providers (`config/newsroom.php`, `speech`; code in `app/Speech`), tried in
order. When none answers, the show plays with captions only: nothing fails.

```env
NEWSROOM_SPEECH=openai               # a comma list, tried in order: openai,studio,elevenlabs; empty = captions only
NEWSROOM_SPEECH_URL=http://127.0.0.1:8880
```

| Provider | What | Settings |
|---|---|---|
| `openai` | anything with OpenAI's `POST /v1/audio/speech`: **Kokoro-FastAPI** (the starter cast's voices), LocalAI, OpenAI | `url`, `key` (hosted only), `model` (`kokoro`; OpenAI: `tts-1`), `default_voice`, `voices` |
| `studio` | a voice studio: `POST /api/tts {text, voice, speed, speaker}` → MP3 with `X-Audio-Seconds` (a small TTS service in front of Kokoro or Piper) | `url`, `voices` |
| `elevenlabs` | ElevenLabs, hosted | `key` (`ELEVENLABS_API_KEY`), `model`, `default_voice`, `voices` (voice ids) |

## Voices

Each cast member has one voice key (`app/Support/Cast.php`), e.g. `kokoro-af_heart`, or a blend of two,
`kokoro-bf_emma-2--bf_alice-1`. A provider turns the key into its own voice:

1. its `voices` map (`'kokoro-af_heart' => 'nova'`): a pack gives one per provider it supports;
2. on `openai`, Kokoro keys as Kokoro-FastAPI names: `af_heart`, and blends as `bf_emma(2)+bf_alice(1)`;
3. otherwise its `default_voice`.

So the starter cast speaks with its own voices on Kokoro-FastAPI with no mapping at all, and on OpenAI or
ElevenLabs once the pack maps the keys.

## Running Kokoro

[Kokoro-FastAPI](https://github.com/remsky/Kokoro-FastAPI) (Apache 2.0), CPU or GPU image, port 8880. The voices
download with the image; none are kept in this repo. Piper voices have licences of their own, voice by voice (some
non-commercial): check before publishing audio made with them.

## Checked

2026-12-03: `openai` against Kokoro-FastAPI, a single voice and a blend; the length read from the MP3's frames
(4.15 s) matched ffprobe.
