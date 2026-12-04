<?php

/*
 * The engine's tuning: sources, schedules, broadcast, stories, health. A pack overlays any of it (Support\Pack).
 *
 * Each entry in 'sources' becomes a row in the `sources` table the first time
 * `php artisan feeds:poll` runs. Change poll_minutes here, then run
 * `php artisan feeds:sync` (or just wait for the next poll) to apply it.
 */

use App\Feeds;
use App\Jobs;
use App\Watches\Rules\Air;
use App\Watches\Rules\Mesh;
use App\Watches\Rules\Nearby;
use App\Watches\Rules\NewsSpike;
use App\Watches\Rules\OfficialWarnings;
use App\Watches\Rules\Quakes;
use App\Watches\Rules\Sea;
use App\Watches\Rules\Space;
use App\Watches\Rules\Storms;
use App\Watches\Rules\Supply;

/*
 * Where the newsroom keeps its files (the SQLite database when that is the database, the public SQLite file, Bluesky's
 * pages): NEWSROOM_DATA_DIR, else the SQLite file's folder, else database/.
 */
$dataDir = env('NEWSROOM_DATA_DIR') ?: ((env('DB_CONNECTION', 'sqlite') === 'sqlite' && env('DB_DATABASE')) ? dirname((string) env('DB_DATABASE')) : database_path());

return [

    // Some APIs ask for a descriptive User-Agent; be a polite client.
    'user_agent' => 'OpenNewsroom/0.1 (self-hosted; +https://github.com/Zaskoda/open-newsroom)',
    // Archon (optional): a companion with a face that speaks the newsroom's notices aloud and answers on Discord. Off
    // unless ARCHON_URL names its face server. Its parts: the notices (newsroom.notify), the hourly spoken update and
    // the overnight facts (archon:bulletin, archon:overnight: scheduled only when ARCHON_URL is set), and answering on
    // Discord (converse, below; off by default). Who it is and whose it is come from the pack.
    'archon' => ['url' => env('ARCHON_URL'), 'token' => env('ARCHON_TOKEN'),
        'owner' => 'your owner',          // in its rules: "People other than {owner} read and write here …"
        'machine_names' => null,          // the machines to report on; null: all the face server knows
        'identity' => 'I am Archon, the voice of {newsroom}, a self-hosted newsroom. I run locally and watch the open web, so my owner does not have to.',
        'machines' => '',                 // a sentence about its machines, told only to the owner
    ],

    // Archon answering on Discord (`php artisan archon:converse`, Services\Converse; docs/ARCHON.md). It reads and
    // sends only through Connections, Archon's Discord gateway, with a client token granted `discord-talk`
    // (CONNECT_TOKEN: never commit one): what Connections' gateway heard for Archon, or (gateway down) the places listed
    // on its Discord card. Off by default.
    'converse' => [
        'enabled' => (bool) env('CONVERSE_ENABLED', false),
        'connect_url' => env('CONNECT_URL'),
        'connect_token' => env('CONNECT_TOKEN'),
        'poll' => 5,                 // seconds between looks at each place
        'places_every' => 60,        // seconds between asking Connections where the places are
        'hold_after' => 20,          // seconds a question may wait for the model before a holding line is sent
        'give_up' => 60,             // minutes: a question still waiting this long is answered with an apology instead
        'history' => 4,              // earlier turns of the same place given to the model (follow-ups)
        'max_tokens' => 500,         // an answer's length (Discord takes 2000 characters a message; longer is split)
        'channel_per_minute' => 6,   // answers per channel: over this, one short note and silence
        'channel_per_hour' => 60,
        'author_per_minute' => 5,    // answers per person (never the owner's own people): over this, one note and silence
        'author_per_hour' => 30,
        // In a channel, Archon answers when it is addressed (a mention, its name in the words, or a follow-up to its own
        // answer within `follow_up` seconds). Otherwise it stays out of it, except that it may, rarely, add a fact when
        // people are talking about something it has news on: at most once per `chime_every` seconds per channel, only
        // when the news search finds something, and only if the model itself judges it has something to add.
        'follow_up' => 180,
        'chime' => (bool) env('CONVERSE_CHIME', true),
        'chime_every' => 1800,
        'chime_min_chars' => 25,
        'lookup' => env('CONVERSE_LOOKUP', true),   // the model first says what to look up for a question (one more short model call)
    ],

    // The newsroom watching itself (Support\Health, `php artisan health:check`): its notices go to newsroom.notify
    // (Archon, ntfy or any webhook). Minutes unless said otherwise. HEALTH_NOTICES=false: check and remember, send nothing.
    'health' => [
        'notices' => (bool) env('HEALTH_NOTICES', true),
        'model_after' => 10,                 // the language model unreachable this long: "… is not answering"
        'queue_notice' => 60,                // oldest waiting llm/default job (or the worker silent) this long: a notice
        'queue_important' => 180,            // … this long: important, spoken
        'queue_clear' => 45,                 // cleared ("caught up") under this
        'failed_every' => 60,                // failed jobs: one notice per batch, at most this often
        'missed_after' => 45,                // an edition not ready this long after its time: missed
        'stuck_after' => 90,                 // a "producing" edition older than this counts as failed
        'catch_up' => (bool) env('HEALTH_CATCH_UP', true),   // produce a missed edition late, once, when the model answers again
        'catch_up_within' => 240,            // … only if it was due less than this long ago
        'catch_up_clear' => 60,              // … and not when the next edition is produced within this
        'missed_keep' => 720,                // a missed edition stays on Archon's face this long at most
        'feed_day' => 1440,                  // one source failing every poll this long: a notice
        'feed_repeat' => 10080,              // … repeated weekly while it lasts
        'feeds_ratio' => 0.3,                // many failing at once: this share of the feeds polled in 30 min …
        'feeds_min' => 8,                    // … and at least this many
        'voice_after' => 2,                  // failed voice studio probes in a row before "not answering"
        'voice_speak_failures' => 3,         // failed voicings in a row count as a failed probe
        'quiet_min_items' => 30,             // a category is checked for quiet only with this many headlines a week
        'quiet_floor' => 180,                // … and quiet only after this long (and twice its longest gap that week)
        'here_also' => [],                   // official warnings said aloud: at Here and at these places (by name; the pack's)
    ],
    // for the few sites that refuse feed readers (a source sets 'user_agent' => 'browser')
    'browser_user_agent' => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36',

    // How long to keep data (days). Pruned daily by `feeds:prune`.
    // Days to keep. Kept forever (not listed): Wikipedia events, daily/weekly/monthly summaries. Broadcasts: the last 15.
    // The analyst service trims its own call log (30 d), bake-off results (90 d) and claim mentions (365 d) when asked.
    // Early warning (app/Watches). Levels: quiet (logged) · heads_up (shown) · urgent (shown, pushed, kiosks interrupt).
    // THE PLACES BATCH: more to know per place (Support/Happenings; docs/SOURCES.md "Per place"; docs/SHOWS.md "What a
    // place report contains"). Each per-place source polls often but fetches only the places that are due, a few a run,
    // so the requests are spread out instead of arriving together.
    'places' => [
        // Google News per place (Feeds\PlaceNews): the layers searched (not every Noticed place: polling volume), each
        // place every `every_minutes`, at most `per_run` a run; `fresh_hours`: how old a news item a show may still say
        'news' => ['layers' => ['here', 'regular', 'favorite'], 'every_minutes' => 120, 'per_run' => 2, 'max_items' => 12, 'days' => 7, 'fresh_hours' => 48],
        // Wikidata recurring events (Feeds\WikidataEvents): ONE place a run, each place weekly; `ahead_days`: how far
        // ahead a show looks for "coming up"
        'events' => ['every_days' => 7, 'limit' => 40, 'pause_ms' => 1000, 'ahead_days' => 60],
        // the Wikivoyage guide (Feeds\Wikivoyage): big places only (these kinds, no ski areas), weekly, a few a run
        'guide' => ['kinds' => ['city', 'hub'], 'every_days' => 7, 'per_run' => 3, 'sentences' => 3],
        // public holidays in each place's country (Feeds\PlaceHolidays, Nager.Date): said when within `ahead_days`
        'holidays' => ['ahead_days' => 14, 'every_days' => 7],
        // The Long Way Round says at most this many news/event/holiday sentences in the whole trip (one a place)
        'long_way_max' => 10,
    ],

    // the map's extra event layers: layer => event kinds (app/Support/Layers.php)
    'layers' => ['extra_events' => ['fires' => ['fire'], 'volcanoes' => ['volcano'], 'eonet' => ['eonet']]],

    'nasa_api_key' => env('NASA_API_KEY', 'DEMO_KEY'),   // free at api.nasa.gov; DEMO_KEY works at low volume

    'watches' => [
        // until the normal ranges have learned what is usual, only official sources may be urgent (alert fatigue guard)
        'learning_until' => env('WATCHES_LEARNING_UNTIL', '2026-12-03'),
        'push_level' => env('WATCHES_PUSH_LEVEL', 'urgent'),       // urgent, or heads_up to be pushed more often
        'ntfy_url' => env('NTFY_URL'),                             // a self-hosted ntfy server, as the app reaches it
        'ntfy_topic' => env('NTFY_TOPIC'),
        'ntfy_public_url' => env('NTFY_PUBLIC_URL'),               // the address phones subscribe at (default: ntfy_url)
        'rules' => [
            Sea::class,
            Air::class,
            Nearby::class,
            Mesh::class,
            Supply::class,
            NewsSpike::class,
            OfficialWarnings::class,
            Quakes::class,
            Storms::class,
            Space::class,
        ],
    ],

    'retention' => [
        'events' => 30,
        'headlines' => 30,       // raw material; Search covers 30 days
        'metrics' => 30,
        'summaries' => 30,       // hourly briefs
        'log_entries' => 90,     // the situation log
        'fact_cards' => 90,
        'articles' => 14,        // article text: once the facts are taken and the words counted it is not needed long
        'story_facts' => 365,
        'stories' => 365,        // titles + what we know: the record of what happened
        'asks' => 365,
    ],

    // The local model server (llama.cpp router, see ~/ai/GUIDE.md).
    // The VIEWS layer's data: every page's props, written each minute to a standalone SQLite that the
    // pages read (and that a public server could serve as-is). Next to the main database by default.
    'publish' => [
        'path' => env('PUBLISH_PATH', $dataDir.'/public.sqlite'),
    ],

    // Bluesky listener output (compose service "bluesky" writes trends.json here; we write topics.json)
    'bluesky' => [
        'dir' => env('BLUESKY_DIR', $dataDir.'/bluesky'),
    ],

    // Kiosk narration: Piper text-to-speech runs as a container next to the engine (compose service "piper").
    // One event told as two stories (Services\StoryLinks): code proposes pairs, the analyst answers one small question per pair.
    'articles' => ['min_chars' => 700],   // shorter than this is a teaser, not an article

    // THE HOUSE STYLE, "pithy but comprehensive": every fact of value told, nothing told twice, no long explanations.
    // Concrete rules, not adjectives (the local model follows rules). Added by Services\Analyst::ask to the system prompt
    // of every task in `tasks`, and by Jobs\AnswerDiscord to Archon's answers. Keep it short: it is in every such call.
    'house_style' => [
        'rules' => 'HOUSE STYLE: lead with the newest fact; give who, what, where, when and the key number; every fact of value '
            .'appears once and none twice; one sentence per point; no background explanations and no adjectives the material '
            .'does not use; nothing that is not in the material given.',
        'tasks' => ['stories.write', 'broadcast.write', 'situation.write'],
    ],

    // Who may use the admin pages (/admin, /cast, /review and their actions, and the scope edit on a story page). Empty
    // (the default): everyone who can reach the site, which is the home network only. A comma list of addresses or
    // ranges (ADMIN_ALLOW="10.0.0.0/8,100.64.0.0/10") refuses everyone else with 403 (Http\Middleware\AdminOnly).
    'admin' => ['allow' => array_values(array_filter(array_map('trim', explode(',', (string) env('ADMIN_ALLOW', '')))))],

    // The edition's script checked before it is recorded (Services\ScriptCheck): every line about a story against that
    // story's evidence (numbers; the aggregator never named). advise = only record problems (table `advice`, piece
    // `broadcast_check`) | act = repair the line without a model call (and record it) | off.
    'broadcast' => ['check' => env('BROADCAST_CHECK', 'advise'),

        // THE DESKS (Jobs/ProduceBroadcast::deskFor; docs/BROADCAST.md, "Which segment a story belongs to"): which
        // segment tells a story, from its kind (WriteStories::KINDS) and, for the regional desks, its main country. The
        // same table places ordinary and followed stories; a followed story is told at the end of its part by its own
        // field reporter. Topic desks (no `region`) are tried first, in this order; then the Americas, then the world.
        // A story no desk takes (culture, other, a kind not listed) is told in "In other news" (`other`).
        //   kinds    the kinds it takes ('climate-research': a climate story about research, not weather)
        //   region   'americas' (the story's main country is in the Americas) | 'world' (anywhere); `always`: kinds it
        //            takes wherever the story is
        //   title    the segment's title (else the first presenter's role)
        //   cap      stories it tells at most, own and followed: own stories give way first (the next candidate of
        //            another desk takes the slot); a followed story with news is always told
        //   after    (optional) the desk this segment always follows in the running order
        //   parts    who tells it, in turn: presenter = a role of Support/Cast (a part whose presenter is not on the
        //            edition is skipped; a desk with none is off and its stories go to the next desk that takes them);
        //            where = 'us' | 'not-us' (the story's main country) to split a desk between presenters; toss = the
        //            anchor's hand-off ({name}); opener = the same without a name, for a part with followed stories only
        // To add a desk: a row here (and, for a new presenter, a role and a person in Support/Cast).
        'desks' => [
            // told in the markets segment, right after the prices, by the business reporter
            'markets' => ['kinds' => ['economy'], 'cap' => 3, 'parts' => [
                ['presenter' => 'business', 'toss' => "In business news, here's {name}.", 'opener' => 'In business news.']]],
            'science' => ['kinds' => ['science', 'health', 'climate-research'], 'cap' => 4, 'parts' => [
                ['presenter' => 'science', 'toss' => "In science and health, here's {name}.", 'opener' => 'In science and health.']]],
            'tech' => ['kinds' => ['tech'], 'cap' => 4, 'parts' => [
                ['presenter' => 'tech', 'toss' => "In technology, here's {name}.", 'opener' => 'In technology.']]],
            'cyber' => ['kinds' => ['cyber'], 'cap' => 4, 'parts' => [
                ['presenter' => 'cyber', 'toss' => 'Now the cyber report, with {name}.', 'opener' => 'Now the cyber report.']]],
            // since 2026-12-01: two correspondents on every edition, the world's politics first, then Washington's
            'politics' => ['kinds' => ['politics'], 'title' => 'Politics', 'cap' => 4, 'after' => 'world', 'parts' => [
                ['presenter' => 'politics_world', 'where' => 'not-us', 'toss' => "In politics, here's {name}.", 'opener' => 'In politics.'],
                ['presenter' => 'politics_us', 'where' => 'us', 'toss' => 'And in Washington, {name}.', 'opener' => 'And in Washington.']]],
            'americas' => ['region' => 'americas', 'always' => ['local'], 'kinds' => ['conflict', 'politics', 'disaster', 'crime', 'society', 'climate'],
                'cap' => 4, 'parts' => [['presenter' => 'americas', 'toss' => 'Now the Americas, and news closer to home, with {name}.', 'opener' => 'Now the Americas.']]],
            'world' => ['region' => 'world', 'kinds' => ['conflict', 'politics', 'disaster', 'crime', 'society', 'climate'],
                'cap' => 4, 'parts' => [['presenter' => 'world', 'toss' => "To the world news now. Here's {name}.", 'opener' => 'To the world news now.']]],
        ],
    ],

    'stories' => ['check' => env('STORIES_CHECK', true),   // code checks on each written story, one retry (Services\StoryCheck)
        'merge' => [
            'enabled' => env('STORIES_MERGE', true),
            'per_run' => 6,          // pairs asked about in each hourly WriteStories run (about 10 s each on a local model)
            'min_shared' => 4,       // distinctive words the two must share (title + latest headlines)
            'min_overlap' => 0.3,    // ...and that share as a part of the smaller story's wording
        ],
        // SCOPES (Services\Scopes, `stories:scopes`): what each story covers, written down, and the membership test against
        // it. The score's points are in Scopes::SCORE. Advisory until the owner has reviewed (table `advice`, piece `scopes`):
        // STORIES_SCOPE_MODE=act lets it attach headlines, release strays, propose pairs and show the scopes to the pair question.
        'scope' => [
            'mode' => env('STORIES_SCOPE_MODE', 'advise'),   // advise = only record what it would do | act = do it (and record it)
            'attach' => 2.0,         // specificity from which a headline is inside a scope (Scopes::SPECIFIC: rare names and places, in the title)
            'release' => 1.0,        // below this it is outside (a stray)
            'slack_days' => 1,       // the time window's slack on each side
            'among' => 150,          // live stories given a scope, most important first
            'per_run' => 4,          // model calls (stories.scope) per run, a retry not counted
            'model_minutes' => 30,   // the model part runs at most this often (stories:scopes runs every 10 minutes)
        ],
        // THE STORY GRAPH (Services\StoryGraph): clusters of connected stories, and connections nobody has reported.
        'graph' => [
            'among' => 300,          // live stories in the graph
            'common_min' => 5,       // an entity in more stories than this (or common_share of them) joins nothing
            'common_share' => 0.02,
            'rare' => 3,             // an entity in at most this many stories weighs 1 (more: 0.5; a place ×0.75; a country 0)
            'join' => 1.75,          // two stories join when what they share weighs this, a rare person or organisation among it
            'max_size' => 12,        // no cluster grows past this by shared entities (strongest pairs first); judged links still join
            'bears_per_run' => 2,    // model calls (stories.bears) per run
            'bears_hours' => 72,     // the two stories seen within this many hours of each other
        ],
    ],

    // DATA AS FACTS (Services\DataFacts, `stories:data`): significant measured events (quakes, GDACS alerts…) attached to the
    // story about them as measured facts, or starting a story by themselves. Runs in advisory mode until the owner has reviewed
    // what it would do (table `advice`); DATA_FACTS_MODE=act lets it change stories. The significance rules are in the class.
    'data_facts' => [
        'mode' => env('DATA_FACTS_MODE', 'advise'),   // advise = only record what it would do | act = do it (and record it)
        'hours' => 48,           // events considered: the last 48 hours (`--since=96` widens it for a review)
        'attach' => 3.0,         // significance from which an event is attached to its story as facts
        'start' => 4.0,          // ...and from which it starts a story when no news story is about it
        'start_magnitude' => 6.5,   // an earthquake this large starts a story whatever its exposure ("alert us to things in the data")
        'start_kinds' => ['earthquake', 'gdacs'],   // only these may start a story (code can write their text well)
        'grace_minutes' => 20,   // news gets this long after the event to form its own story first
        'start_hours' => 24,     // an event older than this does not start a story any more
        'min_match' => 3.0,      // how well a story must match (kind, place, magnitude, time) to be "about" the event
        'importance' => 1.5,     // a data-started story's importance = significance × this, fading like news (e-folding 24 h)
        'tsunami_from' => 6.5,   // USGS's tsunami flag counts and is told only from this magnitude (USGS sets it even for a 3.7 on a coast)
        'small_below' => 5.0,    // a quake below this gets few facts (magnitude, time, where, felt); from it also depth, PAGER, aftershocks
        'aftershock_km' => 50,   // a quake with a larger one within this distance...
        'aftershock_days' => 7,  // ...and this many days (before or after) belongs to it: counted in its facts, never attached or started alone
    ],

    'narration' => [
        // the Live kiosk's spoken lines: off since 2026-11-29 (nobody was listening; a tenth of the model's day). Off, the kiosk is
        // given no lines at all, so it never reads a stale one.
        'enabled' => env('NARRATION_ENABLED', false),
        // a voice studio (its own service): POST /api/tts → MP3
        'tts_url' => env('NARRATION_TTS_URL'),
    ],

    // Subject taxonomy: group => [label, topics], and which topics each source feeds with its SCOPE ('specialized':
    // always about the subject; 'search': a general outlet filtered to it; 'general': matters only as part of a trend).
    // The pack's own (the interests it follows); the engine has none.
    'topic_groups' => [],
    'source_topics' => [],

    // The analyst service (newsroom.llm.driver analyst): all language-model work goes through it (it picks the model per task).
    'analyst' => [
        'url' => env('ANALYST_URL', 'http://127.0.0.1:8090'),
        'token' => env('ANALYST_TOKEN'),
        'timeout' => 1200,   // seconds; local models can take many minutes on a big task
    ],

    /*
     * What counts as "notable" for the hourly situation report (app/Services/SignalDetector.php).
     * Anything below these thresholds is considered normal and is NOT sent to the model.
     */
    'signals' => [
        'quake_big' => 6.0,             // any quake this big since the last report
        'quake_near_km' => 500,         // M4.5+ within this distance of one of your locations
        'quake_spike_factor' => 2.5,    // hourly count vs the 7-day hourly average
        'index_move_pct' => 1.5,        // stock index day move
        'commodity_move_pct' => 2.5,    // oil, gold
        'fx_move_pct' => 1.0,           // USD/MXN, EUR/USD
        'crypto_move_pct' => 4.0,       // BTC/ETH day move
        'crypto_hour_pct' => 2.0,       // BTC move since the last report
        'vix_level' => 30,              // fear gauge
        'kp_storm' => 5,                // geomagnetic storm (G1+)
        'storm_near_km' => 1000,        // a tropical system this close to any of your locations is critical
        'gust_kt' => 40,                // damaging gusts at a location
        'kite_kt' => 12,                // home wind reaches kiteable (fun signal)
        'aqi_unhealthy' => 150,         // US AQI
        'mil_aircraft_factor' => 1.5,   // vs the 7-day average
        'repeat_after_hours' => 6,      // don't repeat an unchanged finding within this window
    ],

    /*
     * The schedule (registered in routes/console.php; the admin page shows the same list with countdowns).
     * Times are UTC unless 'timezone' is set. Everything except 'always' entries pauses while the
     * system is switched OFF on the admin page.
     */
    'schedule' => [
        'gears' => ['label' => 'Analyst gears (how far behind?)', 'cron' => '* * * * *', 'command' => 'analyst:gears', 'always' => true],
        'feeds' => ['label' => 'Fetch feeds that are due', 'cron' => '* * * * *', 'command' => 'feeds:poll'],
        'translate' => ['label' => 'Translate local headlines', 'cron' => '3-59/10 * * * *', 'job' => Jobs\TranslateHeadlines::class],
        // the model's load, 2026-11-29: busy 68% of the day, 5% of it on the editions. the owner chose: the situation check every
        // 30 minutes (was 10), stories written hourly at :32 (was every 20 min; :32 is before each edition's :45), the world
        // brief every 3 hours (before each edition) and claims every 3 hours (both were hourly), kiosk narration off.
        'situation' => ['label' => 'Situation check', 'cron' => '5,35 * * * *', 'job' => Jobs\SituationReport::class],
        'world_brief' => ['label' => 'World brief', 'cron' => '28 2,5,8,11,14,17,20,23 * * *', 'job' => Jobs\GenerateSummary::class, 'args' => ['world_brief']],
        'earth_note' => ['label' => 'Earth and systems note (one call over all the data)', 'cron' => '20 5,11,17,23 * * *', 'timezone' => 'home', 'job' => Jobs\EarthNote::class],
        'locations_brief' => ['label' => 'Weather brief', 'cron' => '28 */2 * * *', 'job' => Jobs\GenerateSummary::class, 'args' => ['locations_brief']],
        // a fresh spoken line for each kiosk slide whose facts changed (one analyst call + Piper)
        // hand new headlines + social posts to the analyst's claim memory (matches, new claims, resurfacing)
        'claims' => ['label' => 'Claim tracking', 'cron' => '52 */3 * * *', 'job' => Jobs\TrackClaims::class],
        // stories: group coverage (code, every 10 min), read the best articles one at a time, name + summarise the top stories
        'search_index' => ['label' => 'Search index (what changed; no model)', 'cron' => '6-59/10 * * * *', 'command' => 'search:index', 'always' => true],
        'stories' => ['label' => 'Group headlines into stories', 'cron' => '1-59/10 * * * *', 'job' => Jobs\BuildStories::class],
        'stories_data' => ['label' => 'Measured events as story facts (no model)', 'cron' => '4-59/10 * * * *', 'command' => 'stories:data', 'always' => true],
        // scopes after the grouping (:01) and the search index (:06); code every run, the model part queued on llm-bulk
        'stories_scopes' => ['label' => 'Story scopes and the graph (code; model part queued)', 'cron' => '8-59/10 * * * *', 'command' => 'stories:scopes', 'always' => true],
        'watches' => ['label' => 'Early-warning watches (rules)', 'cron' => '*/2 * * * *', 'command' => 'watches:run'],
        'analysts' => ['label' => 'Data analysts: findings (unusual readings)', 'cron' => '4-59/15 * * * *', 'command' => 'analysts:scan'],
        'archon_bulletin' => ['label' => "Archon's hourly spoken update", 'cron' => '0 * * * *', 'command' => 'archon:bulletin', 'needs' => 'engine.archon.url'],
        // the newsroom watching itself (the model, the queue, missed editions, feeds, the voice studio, warnings at Here): its notices
        'health' => ['label' => 'Health check (notices; no model)', 'cron' => '*/5 * * * *', 'command' => 'health:check', 'always' => true],
        // the facts Archon's morning report is made from: one quiet message
        'archon_overnight' => ['label' => 'Archon: overnight facts for the morning report', 'cron' => '20 7 * * *', 'timezone' => 'home', 'command' => 'archon:overnight', 'always' => true, 'needs' => 'engine.archon.url'],
        'baselines' => ['label' => 'Learn normal ranges', 'cron' => '17 * * * *', 'command' => 'baselines:compute'],
        'images' => ['label' => 'Pick story images (linked, by rules)', 'cron' => '3,23,43 * * * *', 'job' => Jobs\PickImages::class],
        'fact_cards' => ['label' => 'Fact cards (read articles)', 'cron' => '2,22,42 * * * *', 'job' => Jobs\FactCards::class],
        'write_stories' => ['label' => 'Write top stories', 'cron' => '32 * * * *', 'job' => Jobs\WriteStories::class],
        // the Broadcast: two editions a day since 2026-11-30 (were four: 06:00, 12:00, 18:00, 22:00). Production starts a quarter
        // of an hour before each edition's time in Broadcast::EDITIONS, which the health check uses to notice a missed one.
        // BROADCAST_FOUR=true brings midday and the nightly edition back (then restore their times in Broadcast::EDITIONS too).
        'broadcast_morning' => ['label' => 'Broadcast: morning edition (after the American markets open)', 'cron' => '0 9 * * *', 'timezone' => 'home', 'job' => Jobs\ProduceBroadcast::class, 'args' => ['morning']],
        'broadcast_evening' => ['label' => 'Broadcast: evening edition', 'cron' => '30 17 * * *', 'timezone' => 'home', 'job' => Jobs\ProduceBroadcast::class, 'args' => ['evening']],
        'broadcast_midday' => ['label' => 'Broadcast: midday edition', 'cron' => '45 11 * * *', 'timezone' => 'home', 'job' => Jobs\ProduceBroadcast::class, 'args' => ['midday'], 'off' => ! env('BROADCAST_FOUR', false)],
        'broadcast_overnight' => ['label' => 'Broadcast: nightly edition (calmer, Howard the owl)', 'cron' => '45 21 * * *', 'timezone' => 'home', 'job' => Jobs\ProduceBroadcast::class, 'args' => ['overnight'], 'off' => ! env('BROADCAST_FOUR', false)],
        // On the Hour: what changed in the last hour, from data (no model); no episode when nothing changed
        // Switched off 2026-11-28 (not watched, and each episode costs voices and a recording). HOURLY_ENABLED=true brings it back.
        'hourly' => ['label' => 'On the Hour (only what changed; no model)', 'cron' => '0 * * * *', 'job' => Jobs\ProduceHourly::class, 'off' => ! env('HOURLY_ENABLED', false)],
        'narration' => ['label' => 'Kiosk narration', 'cron' => '8,28,48 * * * *', 'job' => Jobs\NarrateSlides::class, 'off' => ! env('NARRATION_ENABLED', false)],
        'space_brief' => ['label' => 'Ham radio brief', 'cron' => '38 */3 * * *', 'job' => Jobs\GenerateSummary::class, 'args' => ['space_brief']],
        // early morning at home, so the digest is ready to read by 6:00 (takes ~25 min)
        'daily' => ['label' => 'Daily digest (notes + summary)', 'cron' => '0 5 * * *', 'timezone' => 'home', 'job' => Jobs\DailyNotes::class],
        // the long memory: kept forever
        'weekly' => ['label' => 'Weekly summary', 'cron' => '40 6 * * 1', 'timezone' => 'home', 'job' => Jobs\PeriodSummary::class, 'args' => ['weekly']],
        'monthly' => ['label' => 'Monthly summary', 'cron' => '10 7 1 * *', 'timezone' => 'home', 'job' => Jobs\PeriodSummary::class, 'args' => ['monthly']],
        // the views' data: always on (it fetches nothing; turned-off pages keep showing the last data)
        'publish' => ['label' => 'Publish view data', 'cron' => '* * * * *', 'command' => 'views:publish', 'always' => true],
        'prune' => ['label' => 'Prune old data', 'cron' => '30 4 * * *', 'command' => 'feeds:prune', 'always' => true],
        'prune_failed' => ['label' => 'Prune failed jobs', 'cron' => '0 0 * * *', 'command' => 'queue:prune-failed --hours=168', 'always' => true],
    ],

    // What matters around a place, by its name (Support\Profiles; a place's own profile overrides any of it). Keyed by
    // name, so a pack adds its places to these. coastal: on the shore (tsunami, surf, sargassum); sea_point: an inland
    // place's nearby coast [name, lat, lon]; sports: what it is known for (kite, windsurf, surf, dive, snow: the
    // Conditions segment); spot_sea: where offshore to read the sea for a water-sports spot; airport: nearest ICAO;
    // hosts: who reports from there (a cast key; Support\PlaceReports).
    'place_facts' => [
        'coastal' => array_fill_keys(['Los Angeles', 'San Francisco', 'Seattle', 'New York', 'Lisbon', 'Cape Town', 'Tokyo',
            'Da Nang', 'Montevideo', 'Oslo', 'Stockholm', 'Santa Cruz'], true),
        'sea_point' => ['Philadelphia' => ['Atlantic City', 39.3643, -74.4229]],
        'sports' => [
            'Santa Cruz' => ['surf'], 'Whistler' => ['snow'], 'Stevens Pass' => ['snow'], 'Crystal Mountain' => ['snow'],
            'Winter Park' => ['snow'], 'Breckenridge' => ['snow'], 'Keystone' => ['snow'], 'Arapahoe Basin' => ['snow'],
            'Crested Butte' => ['snow'], 'Wolf Creek' => ['snow'], 'Purgatory' => ['snow'], 'Steamboat Springs' => ['snow'],
            'Red River' => ['snow'], 'Angel Fire' => ['snow'], 'Tyrol Basin' => ['snow'], 'Centro de Ski Pucón' => ['snow'], 'Chamonix' => ['snow'],
        ],
        'spot_sea' => ['Santa Cruz' => [36.94, -122.02]],
        'airport' => ['Austin' => 'KAUS', 'Denver' => 'KDEN', 'Boulder' => 'KDEN', 'Seattle' => 'KSEA', 'New York' => 'KJFK',
            'Phoenix' => 'KPHX', 'San Francisco' => 'KSFO', 'Philadelphia' => 'KPHL', 'Los Angeles' => 'KLAX', 'Dallas' => 'KDFW'],
        'hosts' => ['Austin' => 'echo', 'Dallas' => 'armando', 'Denver' => 'buff', 'Boulder' => 'cliff', 'Seattle' => 'finn',
            'San Francisco' => 'otto', 'Los Angeles' => 'kai', 'Phoenix' => 'kai', 'New York' => 'carrie', 'Philadelphia' => 'rocky',
            'Whistler' => 'marmie'],
    ],

    // the sources: the pack's list (packs/<name>/sources.php, loaded by Support\Pack), the owner's changes over it in the
    // `sources` table (Support\Sources::all). The engine itself ships none.
    'sources' => [],
];
