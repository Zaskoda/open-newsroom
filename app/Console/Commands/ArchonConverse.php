<?php

namespace App\Console\Commands;

use App\Services\ConnectError;
use App\Services\Converse;
use Illuminate\Console\Command;

/**
 * Archon on Discord, running for good (the compose service `converse`): every few seconds it looks in each of the
 * owner's places for new messages and queues the answers (Services\Converse). Off unless CONVERSE_ENABLED=true and
 * CONNECT_TOKEN is set; while off it only checks again now and then, so the container can stay up.
 *
 *   php artisan archon:converse           run
 *   php artisan archon:converse --once    one look round, then stop (for trying it by hand)
 */
class ArchonConverse extends Command
{
    protected $signature = 'archon:converse {--once : one look round, then stop}';

    protected $description = 'Archon answers on Discord (DMs and channels listed in Connections)';

    public function handle(Converse $converse): int
    {
        $failing = 0;
        $wait = 5;
        do {
            $c = config('engine.converse');
            if (! $c['enabled'] || ! $c['connect_token']) {
                $this->line('archon:converse is off (CONVERSE_ENABLED, CONNECT_TOKEN).');
                if ($this->option('once')) {
                    return self::SUCCESS;
                }
                sleep(60);

                continue;
            }
            try {
                $wait = $converse->tick();
                if ($failing) {
                    $this->info('Connections answers again.');
                }
                $failing = 0;
            } catch (ConnectError $e) {
                // Connections down or refusing: said once, then quieter, slower tries (Discord cannot be told: it is
                // the only way there)
                if (! $failing++) {
                    $this->error("Connections: {$e->getMessage()}");
                    logger()->warning("converse: Connections: {$e->getMessage()}");
                }
            } catch (\Throwable $e) {
                $this->error('converse: '.$e->getMessage());
                logger()->error('converse: '.$e->getMessage());
                $failing++;
            }
            if (! $this->option('once')) {
                sleep($failing ? min(60, 5 * $failing) : $wait);
            }
        } while (! $this->option('once'));

        return self::SUCCESS;
    }
}
