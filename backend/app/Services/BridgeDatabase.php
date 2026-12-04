<?php

namespace App\Services;

use App\Support\LocalAppKey;
use Closure;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class BridgeDatabase
{
    public function __construct(private R2DatabaseObject $object) {}

    public function prepare(Closure $migrate): int
    {
        if (config('database.default') !== 'sqlite') {
            throw new RuntimeException('Mini App storage requires the SQLite connection.');
        }

        $store = config('bridge.data_store');
        if ($store === 'r2' && ! config('app.key')) {
            throw new RuntimeException('Set APP_KEY in env.docker before starting the Mini App in R2 mode.');
        }

        return match ($store) {
            'local' => $this->prepareLocal($migrate),
            'r2' => $this->usingR2(function () use ($migrate): int {
                if ($migrate() !== 0) {
                    throw new RuntimeException('Could not prepare the Mini App database.');
                }

                return 0;
            }, initialize: true),
            default => throw new RuntimeException('Set BRIDGE_DATA_STORE to local or r2.'),
        };
    }

    public function usingR2(Closure $operation, bool $initialize = false): mixed
    {
        // PHP-FPM workers in this container share the lock for the full database operation.
        $lock = fopen(sys_get_temp_dir().'/zalo-miniapp-db.lock', 'c');
        $deadline = hrtime(true) + 5_000_000_000;
        while (! flock($lock, LOCK_EX | LOCK_NB)) {
            if (hrtime(true) >= $deadline) {
                fclose($lock);
                throw new R2DatabaseException('The Mini App database is busy.');
            }

            usleep(50_000);
        }

        $path = null;
        $original = config('database.connections.sqlite');
        try {
            $path = tempnam(sys_get_temp_dir(), 'miniapp-');
            $etag = $this->object->download($path);
            if ($etag === null) {
                if (! $initialize) {
                    throw new R2DatabaseException('The Mini App database object is missing from R2.');
                }

                file_put_contents($path, '');
            } elseif (file_get_contents($path, length: 16) !== "SQLite format 3\0") {
                throw new R2DatabaseException('The R2 database object is not a SQLite database.');
            }

            $before = hash_file('sha256', $path);
            config(['database.connections.sqlite' => array_replace($original, [
                'url' => null,
                'database' => $path,
                'journal_mode' => 'delete',
            ])]);
            DB::purge('sqlite');

            $result = $operation();
            DB::purge('sqlite');
            clearstatcache(true, $path);
            $after = hash_file('sha256', $path);
            if ($before !== $after) {
                $this->object->upload($path, $after, $etag);
            }

            return $result;
        } finally {
            DB::purge('sqlite');
            config(['database.connections.sqlite' => $original]);
            if (is_string($path)) {
                unlink($path);
            }
            fclose($lock);
        }
    }

    private function prepareLocal(Closure $migrate): int
    {
        $path = (string) config('database.connections.sqlite.database');
        if (! config('app.key')) {
            config(['app.key' => LocalAppKey::initialize($path)]);
        }

        if (! is_file($path) && (! touch($path) || ! chmod($path, 0600))) {
            throw new RuntimeException('Could not create the local Mini App database.');
        }

        return $migrate();
    }
}
