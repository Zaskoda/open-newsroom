<?php

namespace App\Console\Commands;

use App\Models\Location;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * First setup, in a few questions: which pack, which language model, which voices, which database, where home is. Writes the answers
 * into .env, creates the database, and adds your home place (looked up by name; never located automatically).
 *
 *   php artisan newsroom:install
 *   docker compose run --rm app php artisan newsroom:install
 *   php artisan newsroom:install --no-interaction --llm-url=http://127.0.0.1:11434 --llm-model=qwen3:8b --speech=none --place=Lisbon
 *
 * Run it again any time: it asks again, with your current answers as the defaults.
 */
class NewsroomInstall extends Command
{
    protected $signature = 'newsroom:install {--pack= : a folder in packs/} {--url= : the address you will open it at}
        {--llm-url= : an OpenAI-compatible server} {--llm-model=} {--llm-key=}
        {--speech= : kokoro | studio | none} {--speech-url=} {--db= : sqlite | pgsql | mariadb | mysql} {--db-host=} {--db-port=} {--db-name=}
        {--db-user=} {--db-password=} {--place= : your home place, by name} {--samples : add the pack\'s sample places}';

    protected $description = 'Set up Open Newsroom: pack, language model, voices, database, home place';

    public function handle(): int
    {
        $env = app()->environmentFilePath();
        if (! is_file($env)) {
            copy(base_path('.env.example'), $env);
            $this->line('Made .env from .env.example.');
        }
        $this->info('Open Newsroom setup. Enter keeps the value in brackets.');

        // the pack
        $packs = array_values(array_filter(array_map('basename', glob(base_path('packs/*'), GLOB_ONLYDIR) ?: []), fn ($p) => is_file(base_path("packs/{$p}/pack.php"))));
        $pack = $this->option('pack') ?? ($this->input->isInteractive() && count($packs) > 1
            ? $this->choice('Which pack (the feeds, cast and places it starts with)?', $packs, array_search($this->current('NEWSROOM_PACK', 'starter'), $packs) ?: 0)
            : $this->current('NEWSROOM_PACK', 'starter'));
        if (! in_array($pack, $packs, true)) {
            $this->error("No pack '{$pack}' in packs/.");

            return self::FAILURE;
        }
        $set = ['NEWSROOM_PACK' => $pack];
        $set['APP_URL'] = $this->option('url') ?? $this->answer('The address you will open it at', $this->current('APP_URL', 'http://localhost:8080'));

        // the language model
        $this->line('');
        $this->line('<comment>The language model</comment>: any OpenAI-compatible server (llama.cpp, Ollama, vLLM, LM Studio, OpenRouter, OpenAI).');
        $url = rtrim((string) ($this->option('llm-url') ?? $this->answer('Its address (without /v1)', $this->current('NEWSROOM_LLM_URL', 'http://127.0.0.1:11434'))), '/');
        $key = $this->option('llm-key') ?? ($this->input->isInteractive() ? (string) $this->secret('Its API key (Enter for none)') : $this->current('NEWSROOM_LLM_KEY', ''));
        $models = $this->models($url, $key);
        $model = $this->option('llm-model') ?? (($models && $this->input->isInteractive())
            ? $this->choice('Which model?', $models, array_search($this->current('NEWSROOM_LLM_MODEL', ''), $models) ?: 0)
            : $this->answer('The model\'s name on that server', $this->current('NEWSROOM_LLM_MODEL', $models[0] ?? '')));
        if (! $models) {
            $this->warn("No answer from {$url}/v1/models yet: fine if the server is not running now; check the address later.");
        }
        $set += ['NEWSROOM_LLM' => 'direct', 'NEWSROOM_LLM_URL' => $url, 'NEWSROOM_LLM_MODEL' => (string) $model, 'NEWSROOM_LLM_KEY' => (string) $key];

        // the voices
        $this->line('');
        $speech = $this->option('speech') ?? ($this->input->isInteractive()
            ? $this->choice('The cast\'s voices', ['kokoro' => 'Kokoro-FastAPI (docker compose --profile voice)', 'studio' => 'a voice studio', 'none' => 'none: captions only'], 'kokoro')
            : 'kokoro');
        if ($speech === 'none') {
            $set['NEWSROOM_SPEECH'] = '';
        } elseif ($speech === 'studio') {
            $set += ['NEWSROOM_SPEECH' => 'studio', 'NEWSROOM_STUDIO_URL' => (string) ($this->option('speech-url') ?? $this->answer('The voice studio\'s address', $this->current('NEWSROOM_STUDIO_URL', '')))];
        } else {
            $set += ['NEWSROOM_SPEECH' => 'openai', 'NEWSROOM_SPEECH_URL' => (string) ($this->option('speech-url') ?? $this->answer('Kokoro-FastAPI\'s address', $this->current('NEWSROOM_SPEECH_URL', 'http://kokoro:8880')))];
        }

        // the database
        $this->line('');
        $conn = $this->option('db') ?? ($this->input->isInteractive()
            ? $this->choice('The database', ['sqlite' => 'SQLite: a file, nothing to run (plenty for one house)', 'pgsql' => 'PostgreSQL (docker compose --profile postgres)',
                'mariadb' => 'MariaDB (docker compose --profile mariadb)', 'mysql' => 'MySQL: a server you run'], $this->current('DB_CONNECTION', 'sqlite'))
            : $this->current('DB_CONNECTION', 'sqlite'));
        if (! in_array($conn, ['sqlite', 'pgsql', 'mariadb', 'mysql'], true)) {
            $this->error("No database '{$conn}': sqlite, pgsql, mariadb or mysql.");

            return self::FAILURE;
        }
        $set['DB_CONNECTION'] = $conn;
        if ($conn !== 'sqlite') {
            $was = $this->current('DB_CONNECTION', 'sqlite') === $conn;   // a new kind of database: its own defaults, not the old one's
            $set += [
                'DB_HOST' => (string) ($this->option('db-host') ?? $this->answer('Its host', $was ? $this->current('DB_HOST', '') : ['pgsql' => 'postgres', 'mariadb' => 'mariadb', 'mysql' => '127.0.0.1'][$conn])),
                'DB_PORT' => (string) ($this->option('db-port') ?? $this->answer('Its port', $was ? $this->current('DB_PORT', '') : ($conn === 'pgsql' ? '5432' : '3306'))),
                'DB_DATABASE' => (string) ($this->option('db-name') ?? $this->answer('The database\'s name', $was ? $this->current('DB_DATABASE', 'newsroom') : 'newsroom')),
                'DB_USERNAME' => (string) ($this->option('db-user') ?? $this->answer('The user', $was ? $this->current('DB_USERNAME', 'newsroom') : 'newsroom')),
            ];
            // compose's database takes the password from .env when it first starts: a new one is made if there is none
            $set['DB_PASSWORD'] = (string) ($this->option('db-password') ?? ($this->current('DB_PASSWORD') ?: bin2hex(random_bytes(12))));
        }

        if (! $this->current('APP_KEY')) {
            $set['APP_KEY'] = 'base64:'.base64_encode(random_bytes(32));
        }
        $this->write($env, $set);
        $this->info('Saved to .env.');

        // the database (with what was just saved: this process read .env before), and home
        $this->useDatabase($set);
        try {
            DB::connection()->getPdo();
        } catch (\Throwable $e) {
            $this->warn('The database is not answering yet ('.Str::limit($e->getMessage(), 120).').');
            $this->line('Start it, then run this again (your answers are kept): '.match ($conn) {
                'pgsql' => 'docker compose --profile postgres up -d postgres',
                'mariadb' => 'docker compose --profile mariadb up -d mariadb',
                default => 'your database server',
            });

            return self::FAILURE;
        }
        $this->call('migrate', ['--force' => true]);
        $place = $this->option('place') ?? ($this->input->isInteractive() && ! Location::where('is_home', true)->exists()
            ? $this->answer('Your home place, by name (Enter to skip; add places later with locations:add)') : null);
        if ($place) {
            $this->call('locations:add', ['name' => $place, '--home' => true, '--layer' => 'here'] + ($this->input->isInteractive() ? [] : ['--pick' => 1]));
        }
        if ($this->option('samples') || (! $place && ! Location::exists() && $this->input->isInteractive() && $this->confirm('Add the pack\'s sample places for now?', true))) {
            $this->call('db:seed', ['--class' => 'LocationSeeder', '--force' => true]);
        }

        $this->line('');
        $this->info('Done. Next:');
        $this->line('  docker compose up -d        (or: php artisan serve, plus schedule:work and queue:work)');
        $this->line("  open {$set['APP_URL']}");
        $this->line('  php artisan sources          the feeds: which are on; `sources on <key>` turns one on');

        return self::SUCCESS;
    }

    /** Point this process at the database just written to .env. */
    private function useDatabase(array $set): void
    {
        $conn = $set['DB_CONNECTION'];
        if ($conn === 'sqlite' && config('database.default') === 'sqlite') {
            return;   // already there (the file's place comes from the data folder, not from these answers)
        }
        if ($conn !== 'sqlite') {
            config(["database.connections.{$conn}" => array_merge((array) config("database.connections.{$conn}"), [
                'host' => $set['DB_HOST'], 'port' => $set['DB_PORT'], 'database' => $set['DB_DATABASE'],
                'username' => $set['DB_USERNAME'], 'password' => $set['DB_PASSWORD']])]);
        }
        config(['database.default' => $conn]);
        DB::purge($conn);
    }

    /** Ask, or keep the default when nobody is there to answer. */
    private function answer(string $question, ?string $default = null): ?string
    {
        return $this->input->isInteractive() ? $this->ask($question, $default) : $default;
    }

    /** The model server's models, or [] when it does not answer. */
    private function models(string $url, string $key): array
    {
        try {
            $http = Http::timeout(5);
            if ($key !== '') {
                $http = $http->withToken($key);
            }

            return collect($http->get("{$url}/v1/models")->throw()->json('data', []))->pluck('id')->filter()->values()->all();
        } catch (\Throwable) {
            return [];
        }
    }

    private function current(string $key, string $default = ''): string
    {
        $line = preg_grep('/^'.preg_quote($key, '/').'=/', @file(app()->environmentFilePath(), FILE_IGNORE_NEW_LINES) ?: []);
        $v = $line ? trim(substr((string) reset($line), strlen($key) + 1)) : '';

        return $v !== '' ? trim($v, '"') : $default;
    }

    /** Set keys in .env: a line that exists is replaced, a new one appended. */
    private function write(string $env, array $set): void
    {
        $text = (string) file_get_contents($env);
        foreach ($set as $k => $v) {
            $v = (string) $v;
            $quoted = preg_match('/[\s#"\'$]/', $v) ? '"'.addcslashes($v, '"\\$').'"' : $v;
            $line = "{$k}={$quoted}";
            $text = preg_match('/^'.preg_quote($k, '/').'=.*$/m', $text)
                ? preg_replace('/^'.preg_quote($k, '/').'=.*$/m', str_replace(['\\', '$'], ['\\\\', '\\$'], $line), $text)
                : rtrim($text)."\n{$line}\n";
        }
        file_put_contents($env, $text);
    }
}
