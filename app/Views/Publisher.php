<?php

namespace App\Views;

use PDO;

/**
 * Writes the VIEWS layer's data: every page's props, display-ready, into a standalone SQLite
 * file (config engine.publish.path). No admin data, no secrets. Written to a temp file and
 * renamed into place, so readers (the pages here, or a public server later) never see a half-written file.
 *
 *   views(page, prop, json, updated_at)   meta(key, value)   — schema version 1
 */
class Publisher
{
    public function __construct(private Pages $pages) {}

    /** @return array{pages: int, props: int, bytes: int, seconds: float} */
    public function publish(): array
    {
        $t0 = microtime(true);
        $path = config('engine.publish.path');
        $tmp = $path.'.'.getmypid().'.tmp';   // one per run: two publishes at once must not share a file
        @unlink($tmp);
        $db = new PDO('sqlite:'.$tmp, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec('PRAGMA journal_mode = OFF; PRAGMA synchronous = OFF;
            CREATE TABLE views (page TEXT NOT NULL, prop TEXT NOT NULL, json TEXT NOT NULL, updated_at INTEGER NOT NULL, PRIMARY KEY (page, prop));
            CREATE TABLE meta (key TEXT PRIMARY KEY, value TEXT NOT NULL);');
        $ins = $db->prepare('INSERT INTO views VALUES (?, ?, ?, ?)');
        $db->beginTransaction();
        $n = 0;
        foreach ($this->pages->all() as $page => $props) {
            foreach ($props as $prop => $compute) {
                try {
                    $ins->execute([$page, $prop, json_encode($compute(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), time()]);
                    $n++;
                } catch (\Throwable $e) {
                    // leave it out: the page computes this prop live instead
                    \Illuminate\Support\Facades\Log::warning("publish {$page}.{$prop} failed: ".$e->getMessage());
                }
            }
        }
        $meta = $db->prepare('INSERT INTO meta VALUES (?, ?)');
        foreach (['schema' => '1', 'published_at' => (string) time(), 'generator' => 'Open Newsroom'] as $k => $v) {
            $meta->execute([$k, $v]);
        }
        $db->commit();
        $db = null;
        @chmod($tmp, 0644);
        rename($tmp, $path);

        return ['pages' => count($this->pages->all()), 'props' => $n, 'bytes' => filesize($path), 'seconds' => round(microtime(true) - $t0, 2)];
    }
}
