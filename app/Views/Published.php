<?php

namespace App\Views;

use PDO;
use Throwable;

/**
 * Reads the published SQLite (written by Publisher each minute). Pages get lazy closures:
 * Inertia's partial reloads still only evaluate the props asked for. If the file is missing or
 * older than MAX_AGE (publisher broken), the prop is computed live instead, so a screen never blanks.
 */
class Published
{
    public const MAX_AGE = 300;   // seconds

    private static ?PDO $pdo = null;

    private static ?bool $fresh = null;

    public static function path(): string
    {
        return config('engine.publish.path');
    }

    /** page => lazy props (published value, or live if stale). */
    public static function props(string $page): array
    {
        $live = app(Pages::class)->all()[$page];

        return collect($live)->map(fn ($compute, $prop) => function () use ($page, $prop, $compute) {
            $json = self::fresh() ? self::read($page, $prop) : null;

            return $json !== null ? json_decode($json, true) : $compute();
        })->all();
    }

    private static function fresh(): bool
    {
        if (self::$fresh === null) {
            try {
                $at = self::pdo()?->query("select value from meta where key = 'published_at'")->fetchColumn();
                self::$fresh = $at && time() - (int) $at <= self::MAX_AGE;
            } catch (Throwable) {
                self::$fresh = false;
            }
        }

        return self::$fresh;
    }

    private static function read(string $page, string $prop): ?string
    {
        try {
            $st = self::pdo()->prepare('select json from views where page = ? and prop = ?');
            $st->execute([$page, $prop]);
            $v = $st->fetchColumn();

            return $v === false ? null : $v;
        } catch (Throwable) {
            return null;
        }
    }

    private static function pdo(): ?PDO
    {
        if (! self::$pdo && is_file(self::path())) {
            self::$pdo = new PDO('sqlite:'.self::path(), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            self::$pdo->exec('PRAGMA query_only = 1');
        }

        return self::$pdo;
    }
}
