# Archon (optional)

Archon is a companion for the newsroom: a face on a screen that speaks the newsroom's notices aloud, says a short
update on the hour, gives a morning report, and answers questions on Discord in its own name. **You do not need it.**
Without it the newsroom runs exactly the same; its notices can go to your phone through ntfy or to any webhook instead.

Archon itself (the face server and its Discord gateway) is a separate application, with its own repository; this
repository holds only the newsroom's side of it, which talks to Archon over the small HTTP interface below. Anything that speaks that interface
can stand in for it.

## Switching it on

In `.env`:

```sh
ARCHON_URL=http://archon.local:8200     # Archon's face server
ARCHON_TOKEN=…                          # the token it gave you (never commit it)
```

With `ARCHON_URL` set:

| Part | What it does | Where |
|---|---|---|
| Notices | the newsroom's notices (editions ready or failed, the model not answering, feeds down, warnings near home) are sent to Archon, which shows and says them | `newsroom.notify` (a pack can point it at Archon's `/api/message`) |
| The hourly update | on the hour, a short spoken update: the weather, Bitcoin, open watches, the next edition…; pick the items on the Admin page | `php artisan archon:bulletin` (scheduled only when `ARCHON_URL` is set) |
| Overnight facts | one quiet message each morning with what happened overnight, as JSON, for Archon's morning report | `php artisan archon:overnight` (likewise) |
| Discord | Archon answers on Discord: private messages, mentions, and listed channels; the newsroom's model writes the answers | `php artisan archon:converse`, off unless `CONVERSE_ENABLED=true` (needs Connections, below) |

Who Archon says it is, and whose it is, are pack settings (`engine.archon` in `packs/<name>/pack.php`):

```php
'engine' => [
    'archon' => [
        'owner' => 'Sam',                          // "People other than Sam read and write here …"
        'identity' => 'I am Archon, the voice of {newsroom}. …',
        'machines' => 'My machines: …',            // told only to the owner
        'machine_names' => null,                   // the machines to report on; null: all the face server knows
    ],
],
```

## Notices

`POST {ARCHON_URL}/api/message` with `Authorization: Bearer {ARCHON_TOKEN}` and a JSON body:

| Field | |
|---|---|
| `source` | who sends it (`newsroom.notify.source`) |
| `level` | `critical` (act now), `important` (today), `notice` (good to know), `ambient` (shown, not said) |
| `title`, `text` | what is shown |
| `speak` | what is said aloud, if anything |
| `voice` | `alert` or `calm`, mapped to the companion's voices by `newsroom.notify.voices` |
| `kind`, `key`, `clear`, `ttl` | a recurring problem is a `condition` with a `key`: raised once, cleared (`clear: true`) when it ends |
| `url` | the newsroom page that helps |
| `icon`, `expression` | hints for the face |

The model's own work is an ambient condition under the key `newsroom.notify.analyst_key` (what it is writing now), and
`<analyst_key>-down` when it stops answering.

## The overnight facts

One message, `kind: event`, `level: ambient`, `title: "Overnight facts"`, with compact JSON as its `text`:

```json
{"v":1,"from":"2026-11-26T07:20:00-06:00","to":"2026-11-27T07:20:00-06:00","on":true,
 "editions":{"expected":["evening","morning"],"ready":["evening","morning"],"late":[],"failed":[],"missed":[]},
 "shows":{"news":2,"places":2},"shows_failed":{},"stories":18,"jobs_failed":2,"failed_names":{"WriteStories":2},
 "jobs_dropped":{"stale":3,"offline":0,"shed":0},"feeds_failing":4,"feeds_failing_day":1,
 "model_down_min":0,"model_down_now":false,"voice_down_min":0,"queue_behind":null}
```

## The face server, read

For the Discord briefing the newsroom reads `GET {ARCHON_URL}/api/state` (`machines`: name → `up`, `load1`, `cores`,
`temp_cpu`, `gpu_work_pct`, `mem_used_pct`, `net.line`; `conditions`: the open notices) and `GET /api/lines` (the
internet lines and whether each is resting). Neither is required: without them the briefing says it cannot see its
machines.

## Discord, through Connections

The newsroom never holds the Discord bot's token. Archon's gateway, Connections, holds it and decides who may be
answered; the newsroom has only a client token granted `discord-talk` (`CONNECT_URL`, `CONNECT_TOKEN`). It asks
Connections where it may talk (`/api/discord/talk/places`), long-polls what was heard (`/api/discord/talk/inbox`),
and sends answers and "typing…" back (`/api/discord/talk/reply`, `/api/discord/talk/typing`).

In a private message every message is a question. In a channel Archon answers only when it is addressed (a mention,
a reply, its name, or a follow-up within three minutes), and may, rarely, add a fact when people talk about something
it has news on (`CONVERSE_CHIME=false` turns that off). The owner's own people get the full briefing; everyone else a
guarded one: the news and whether the system is up, never the owner's home, network or machines.
