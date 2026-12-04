# Open Newsroom

A self-hosted newsroom that watches the world for you and reports back. It reads the feeds you choose, groups what
they say into stories, checks the numbers, and puts it on the air: news editions read by a cast of animal reporters,
with their own voices, on a studio set that runs on any screen in your house.

[![Watch the tour: Avery Eyrie, an eagle, and Octavia Inkwell, an octopus, in the studio](docs/images/tour-poster.jpg)](https://zaskoda.github.io/open-newsroom/tour/)

**[Watch the tour](https://zaskoda.github.io/open-newsroom/tour/)** (80 s, made and voiced by Open Newsroom itself) ·
[download the video (MP4)](https://zaskoda.github.io/open-newsroom/tour/video.mp4) ·
[the project page](https://zaskoda.github.io/open-newsroom/)

> Early days. It runs every day at its author's house; this repository is its first public cut. Expect rough edges.

## What it does

- **Reads the sources you pick.** News outlets, Wikipedia, earthquakes, weather, markets, space weather, and more:
  RSS and JSON feeds plus specialised readers. Each source has a role (first-hand, reporting, aggregator, social,
  data), so a story counts outlets, not reposts.
- **Writes stories, not lists.** Headlines that tell the same event are grouped into one story with what is known,
  the places involved and its history; measured data (a quake, a market move) can start or join a story by itself.
- **Puts it on the air.** Editions through the day, written by your language model and read by the cast on a
  studio set: desks for the world, your places, markets, science, tech, with maps, pictures and data cards. Shows
  between editions: The Rounds (your places), The Long Way Round (everywhere else), On the Hour.
- **Knows where you are.** Home and the places you care about get their own weather, warnings, local news and
  reporters. Nothing is located automatically: you name your places.
- **Watches for trouble.** Storms, quakes, warnings and spikes near your places, with an alert-fatigue guard; urgent
  ones can be pushed to your phone through ntfy.
- **Runs on your machines.** Any OpenAI-compatible model server (llama.cpp, Ollama, vLLM, LM Studio), or Claude;
  any OpenAI-compatible speech server (Kokoro-FastAPI out of the box), ElevenLabs, or captions only. SQLite,
  PostgreSQL, MariaDB or MySQL. One `docker compose up`.
- **Records itself.** An optional recorder turns each edition into a video for a media library; any edition can be
  exported as a static web page.

## A look around

| | |
|---|---|
| ![The top story: open source project makes waves](docs/images/studio-top-story.jpg) | ![Field reporters: breaking, nothing broken](docs/images/studio-breaking.jpg) |
| **The news**, read by the anchor | **Field reporters** follow a story, edition after edition |
| ![Weather: a hundred percent chance of pull requests](docs/images/studio-weather.jpg) | ![Markets: forks outperform spoons](docs/images/studio-markets.jpg) |
| **The weather**, with the days ahead | **Markets**, Bitcoin first |
| ![Today: the hour at a glance](docs/images/today.jpg) | ![Stories: grouped from every outlet's coverage](docs/images/stories.jpg) |
| **Today**, the world and your places at a glance | **Stories**, grouped from every outlet's coverage |
| ![The cast: anchors, desks and field reporters](docs/images/cast.jpg) | ![The voices](docs/images/voices.jpg) |
| **The cast**, each reporter with a face and a voice | **Voices**, any your speech server has |

Every headline in these pictures is made up: they come from the demo's *Good News* fixtures
(`php artisan db:seed --class=ParodySeeder`, and the studio at `/shows/demo/play-parody`). Forks really are outperforming
spoons, though. More on the [project page](https://zaskoda.github.io/open-newsroom/).

## Quick start

You need Docker, and a language model: a local server such as Ollama or llama.cpp, or an API key.

```sh
git clone https://github.com/Zaskoda/open-newsroom.git
cd open-newsroom
cp .env.example .env
docker compose run --rm app php artisan newsroom:install
docker compose up -d
```

`newsroom:install` asks for the address you will open it at, your model server (it lists the server's models), the
voices, the database, and your home place by name. Then open http://localhost:8080.

Optional parts, as compose profiles:

```sh
docker compose --profile voice up -d       # Kokoro-FastAPI on the CPU, for the cast's voices
docker compose --profile local-llm up -d   # Ollama; then: docker compose exec ollama ollama pull qwen3:8b
```

## Make it yours

Everything that makes a newsroom one particular newsroom lives in a **pack** (`packs/<name>/`): its name, its
sources, its cast, its home wording, its interests, its house rules (say, never cover team sports). The `starter`
pack is a general one with sixteen sources, six of them on. Copy it to start your own and set `NEWSROOM_PACK`.

From the command line:

```sh
php artisan sources                       # every source: on or off, its health
php artisan sources on hackernews         # switch one on (or off)
php artisan sources add rss_mypaper rss https://example.com/feed --name="My Paper" --category=local
php artisan locations:add "Lisbon" --home --layer=here   # your home place, by name
```

More: [model providers](docs/MODEL-PROVIDERS.md) · [speech providers](docs/SPEECH-PROVIDERS.md).

## Built with

Laravel, Inertia and Vue, Playwright and ffmpeg for the recorder. Data from the many open sources each pack
lists (USGS, NOAA, Open-Meteo, Wikipedia and others): see each source's own terms.

## Made with AI

Open Newsroom was written with Claude (Anthropic) under its author's direction, and its cast's faces and studio
backgrounds were made with AI too.

## Licence

MIT, for the code and the art alike. See [LICENSE](LICENSE).
