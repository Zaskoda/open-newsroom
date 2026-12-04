<?php

use App\Models\Location;
use Illuminate\Support\Facades\Http;

// php artisan newsroom:install: the answers go into .env, the database is made, home is added by name

beforeEach(function () {
    $this->dir = sys_get_temp_dir().'/install-'.uniqid();
    mkdir($this->dir);
    file_put_contents("{$this->dir}/.env", "APP_NAME=\"Open Newsroom\"\nAPP_KEY=\nNEWSROOM_PACK=starter\nNEWSROOM_LLM_URL=http://old.test\n");
    $this->oldEnvPath = app()->environmentPath();
    app()->useEnvironmentPath($this->dir);
});

afterEach(function () {
    app()->useEnvironmentPath($this->oldEnvPath);
    exec('rm -rf '.escapeshellarg($this->dir));
});

it('writes the answers into .env and adds home by name', function () {
    Http::fake([
        'models.test/v1/models' => Http::response(['data' => [['id' => 'qwen3:8b'], ['id' => 'gemma3']]]),
        'geocoding-api.open-meteo.com/*' => Http::response(['results' => [['name' => 'Lisbon', 'latitude' => 38.72, 'longitude' => -9.14,
            'timezone' => 'Europe/Lisbon', 'country_code' => 'PT', 'admin1' => 'Lisbon']]]),
    ]);

    $this->artisan('newsroom:install', ['--no-interaction' => true, '--pack' => 'starter', '--url' => 'http://news.local:8080',
        '--llm-url' => 'http://models.test/', '--llm-model' => 'qwen3:8b', '--speech' => 'none', '--place' => 'Lisbon'])->assertSuccessful();

    $env = file_get_contents("{$this->dir}/.env");
    expect($env)->toContain('NEWSROOM_PACK=starter')->toContain('APP_URL=http://news.local:8080')
        ->toContain('NEWSROOM_LLM=direct')->toContain('NEWSROOM_LLM_URL=http://models.test')->toContain('NEWSROOM_LLM_MODEL=qwen3:8b')
        ->toContain("NEWSROOM_SPEECH=\n")->toMatch('/^APP_KEY=base64:.+$/m')
        ->and(substr_count($env, 'NEWSROOM_LLM_URL='))->toBe(1)
        ->and($env)->toContain('APP_NAME="Open Newsroom"');
    $home = Location::where('is_home', true)->first();
    expect($home?->name)->toBe('Lisbon')->and($home?->timezone)->toBe('Europe/Lisbon');
});

it('refuses a pack that does not exist', function () {
    $this->artisan('newsroom:install', ['--no-interaction' => true, '--pack' => 'nope', '--speech' => 'none'])->assertFailed();
});

it('sets up Kokoro voices by default, and the sample places when asked', function () {
    Http::fake(['*' => Http::response('', 500)]);
    $this->artisan('newsroom:install', ['--no-interaction' => true, '--pack' => 'starter', '--llm-url' => 'http://127.0.0.1:1', '--llm-model' => 'x', '--samples' => true])->assertSuccessful();
    $env = file_get_contents("{$this->dir}/.env");
    expect($env)->toContain('NEWSROOM_SPEECH=openai')->toContain('NEWSROOM_SPEECH_URL=http://kokoro:8880')
        ->and(Location::count())->toBeGreaterThan(0);
});

it('takes a database server: writes its settings with a new password, and says how to start it when it does not answer', function () {
    Http::fake(['*' => Http::response([], 500)]);
    $default = config('database.default');
    // a kind of database the tests are not running on (the command reconnects the one it is given)
    [$db, $start] = $default === 'pgsql' ? ['mariadb', 'docker compose --profile mariadb up -d mariadb'] : ['pgsql', 'docker compose --profile postgres up -d postgres'];

    $this->artisan('newsroom:install', ['--no-interaction' => true, '--speech' => 'none', '--llm-url' => 'http://models.test',
        '--db' => $db, '--db-host' => '127.0.0.1', '--db-port' => '1'])
        ->expectsOutputToContain($start)->assertFailed();
    config(['database.default' => $default]);   // the command pointed this process at the server it could not reach

    $env = file_get_contents("{$this->dir}/.env");
    expect($env)->toContain("DB_CONNECTION={$db}")->toContain('DB_HOST=127.0.0.1')->toContain('DB_PORT=1')
        ->toContain('DB_DATABASE=newsroom')->toContain('DB_USERNAME=newsroom')->toMatch('/^DB_PASSWORD=[0-9a-f]{24}$/m');
    // run again: the password is kept
    preg_match('/^DB_PASSWORD=(.+)$/m', $env, $m);
    $this->artisan('newsroom:install', ['--no-interaction' => true, '--speech' => 'none', '--llm-url' => 'http://models.test', '--db' => $db])->assertFailed();
    config(['database.default' => $default]);
    expect(file_get_contents("{$this->dir}/.env"))->toContain("DB_PASSWORD={$m[1]}")->toContain('DB_PORT=1');
});
