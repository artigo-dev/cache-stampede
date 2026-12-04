<?php

declare(strict_types=1);

/*
 * This file is part of the artigo/cache-stampede package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Artigo\Cache\Tests\Fixtures;

use Artigo\Cache\MemoLock;
use Artigo\Cache\Tests\Connection;

/*
 * One worker of MemoLockExclusivelyTest: runs a section under
 * exclusively() on the key it is given. Inside, it counts itself in and out
 * in Redis, and counts an overlap when it finds another worker inside.
 * Prints whether the section ran, or the exception that kept it from running.
 *
 *     php exclusive-worker.php <key> <start at, a Unix time> <section, in milliseconds>
 */

require \dirname(__DIR__, 2).'/vendor/autoload.php';

$key = (string) ($argv[1] ?? '');
$startAt = (float) ($argv[2] ?? 0);
$milliseconds = (int) ($argv[3] ?? 40);

$redis = Connection::openSingleNode();
$lock = MemoLock::fromDsn(Connection::dsn());

// every worker of the test asks for the lock at the same moment
if (0 < $wait = $startAt - microtime(true)) {
    usleep((int) ($wait * 1_000_000));
}

try {
    $lock->exclusively($key, static function () use ($redis, $key, $milliseconds): void {
        if (1 < $redis->incr($key.':inside')) {
            $redis->incr($key.':overlaps');
        }

        usleep($milliseconds * 1000);
        $redis->decr($key.':inside');
    });

    echo json_encode(['ran' => true]);
} catch (\Throwable $e) {
    echo json_encode(['ran' => false, 'error' => $e::class.': '.$e->getMessage()]);
}
