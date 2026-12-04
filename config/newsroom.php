<?php

/*
 * The newsroom itself: which pack it runs and who it is. A pack (packs/<name>/pack.php) overlays these values and any
 * other config file's (Support\Pack); the admin pages' settings overlay the pack. Engine defaults here stay general.
 */
return [
    'pack' => env('NEWSROOM_PACK', 'starter'),
    'name' => 'Open Newsroom',             // said on air and shown on screen ("this is the … morning edition")
    'timezone' => env('NEWSROOM_TZ', 'UTC'),   // home time when no home place is set: editions, "this morning", weekends

    // How prompts and labels name home (Support\Home). Empty: from the home place (locations:add <name> --home).
    // local: the label on local news; area: "viewers near …"; about: "a reader in …".
    // Topics of interest the reports watch for, until the owner saves their own (the admin page, Support\Topics).
    'topics' => ['hurricane', 'solar storm', 'AI'],

    'home' => ['local' => null, 'region' => null, 'country' => null, 'area' => null, 'about' => null],
    'leave_out' => [],                     // story kinds never told and ranked 0 (Support\Kinds), e.g. ['sports']
    // the market symbols the Broadcast says, in the order it says them and shows them (Support\MarketTalk)
    'markets' => ['^GSPC', '^IXIC', 'CL=F', 'GC=F', 'BTC-USD'],
    // the places a fresh install starts with (database/seeders/LocationSeeder): [name, region, country, lat, lon, tz, home]
    'places' => [
        ['London', 'England', 'GB', 51.50853, -0.12574, 'Europe/London', true],
        ['New York', 'New York', 'US', 40.71427, -74.00597, 'America/New_York', false],
        ['Tokyo', 'Tokyo', 'JP', 35.6895, 139.69171, 'Asia/Tokyo', false],
        ['Sydney', 'New South Wales', 'AU', -33.86785, 151.20732, 'Australia/Sydney', false],
        ['Cape Town', 'Western Cape', 'ZA', -33.92584, 18.42322, 'Africa/Johannesburg', false],
        ['Mérida', 'Yucatán', 'MX', 20.97537, -89.61696, 'America/Merida', false],   // where Open Newsroom began
    ],

    /*
     * Notices: a new edition, a failure, an urgent watch, what the analyst is doing (Support\Notify). Each is POSTed as
     * JSON (source, level, title, text, speak, icon, url, …) to `url`, with `token` as a bearer token: a home dashboard,
     * a chat bridge, anything that takes a webhook. No url: none are sent.
     */
    'notify' => ['url' => env('NEWSROOM_NOTIFY_URL'), 'token' => env('NEWSROOM_NOTIFY_TOKEN'), 'source' => 'newsroom', 'analyst_key' => 'analyst', 'analyst_name' => 'The language model',
        'voices' => []],   // a notice's voice (alert, calm) as the receiver names its voices

    /*
     * The language model (Services\Analyst::ask). driver `direct`: the engine calls the model itself (App\Llm\Router):
     * any OpenAI-compatible server (llama.cpp, Ollama, vLLM, LM Studio, LocalAI, OpenRouter, OpenAI) and/or Claude.
     * driver `analyst`: a separate analyst service answers (config engine.analyst: url, token), with its own
     * routing, memory and claims. In `direct`, memories and claim tracking are off for now.
     */
    // Where things run, for the words pages and notices use ("the analyst on <model>"); empty: not named.
    'machines' => ['model' => null],

    // Extra links in the menus (outside the app: a voice studio, a services page) and extra screens, [label, url(, about)].
    'links' => ['studio' => [], 'system' => [], 'screens' => []],

    'llm' => [
        'driver' => env('NEWSROOM_LLM', 'direct'),
        'openai' => [
            'url' => env('NEWSROOM_LLM_URL', 'http://127.0.0.1:8080'),   // without /v1; Ollama: http://127.0.0.1:11434
            'key' => env('NEWSROOM_LLM_KEY'),                            // only for hosted servers
            'model' => env('NEWSROOM_LLM_MODEL', 'local'),               // the model name the server knows
            'timeout' => 900,
            'extra' => [],   // merged into every request; llama.cpp + a thinking model: ['chat_template_kwargs' => ['enable_thinking' => false]]
        ],
        'anthropic' => [
            'key' => env('ANTHROPIC_API_KEY'),   // empty: Claude unavailable, its tasks go to the fallback
            'timeout' => 600,
        ],
        // which provider and model answers a task: "stories.write" falls back to "stories", then "default".
        // e.g. 'broadcast' => ['provider' => 'anthropic', 'model' => 'claude-opus-5-5', 'effort' => 'medium']
        'tasks' => [
            'default' => ['provider' => 'openai', 'model' => env('NEWSROOM_LLM_MODEL', 'local')],
        ],
        'fallback_model' => env('NEWSROOM_LLM_MODEL', 'local'),   // on the OpenAI-compatible server, when Claude fails
    ],

    /*
     * Who voices the cast (App\Speech\Speech). Providers are tried in order; none, or all failing: captions only.
     * Each cast member has one voice key (Support\Cast, e.g. kokoro-af_heart); a provider's `voices` maps keys to its
     * own voices, an OpenAI-compatible Kokoro server takes the Kokoro keys as they are, the rest get `default_voice`.
     */
    'speech' => [
        'providers' => array_values(array_filter(explode(',', (string) env('NEWSROOM_SPEECH', 'openai')))),
        // OpenAI's speech endpoint: Kokoro-FastAPI (its default port 8880), LocalAI, OpenAI (model tts-1, key)
        'openai' => [
            'url' => env('NEWSROOM_SPEECH_URL', 'http://127.0.0.1:8880'),
            'key' => env('NEWSROOM_SPEECH_KEY'),
            'model' => env('NEWSROOM_SPEECH_MODEL', 'kokoro'),
            'default_voice' => 'af_heart',
            'voices' => [],
        ],
        // a voice studio (POST /api/tts → MP3 + X-Audio-Seconds)
        'studio' => ['url' => env('NEWSROOM_STUDIO_URL'), 'voices' => []],
        // hosted: a voice id for each cast voice key
        'elevenlabs' => ['key' => env('ELEVENLABS_API_KEY'), 'model' => 'eleven_multilingual_v2', 'default_voice' => '', 'voices' => []],
    ],
];
