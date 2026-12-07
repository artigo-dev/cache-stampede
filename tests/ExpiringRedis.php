<?php

declare(strict_types=1);

/*
 * This file is part of the artigo/cache-stampede package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Artigo\Cache\Tests;

use PHPUnit\Framework\TestCase;

/**
 * A connection to the test server on which a lock expires right after it is
 * looked at: the next PTTL of the key chosen answers what the test chose,
 * and the key is deleted. A lock in its last millisecond, which PTTL answers
 * with 0, is played that way without racing a real expiry.
 */
final class ExpiringRedis extends \Redis
{
    private ?string $key = null;

    private int $answer = 0;

    private bool $looked = false;

    public static function fromDsn(): self
    {
        $url = parse_url(Connection::dsn());
        $host = \is_array($url) && \is_string($url['host'] ?? null) ? $url['host'] : '127.0.0.1';
        $port = \is_array($url) && \is_int($url['port'] ?? null) ? $url['port'] : 6379;
        $redis = new self();

        try {
            $redis->connect($host, $port, 1.0);
        } catch (\Throwable $e) {
            TestCase::markTestSkipped(\sprintf('Redis is not reachable at "%s": %s', Connection::dsn(), $e->getMessage()));
        }

        return $redis;
    }

    /**
     * The next PTTL of $key answers $pttl, and the key is gone after it.
     */
    public function expireAfterLook(string $key, int $pttl): void
    {
        $this->key = $key;
        $this->answer = $pttl;
        $this->looked = false;
    }

    /**
     * Whether that PTTL was asked.
     */
    public function looked(): bool
    {
        return $this->looked;
    }

    public function pttl(string $key): \Redis|int|false
    {
        if ($key !== $this->key) {
            return parent::pttl($key);
        }

        $this->key = null;
        $this->looked = true;
        parent::del($key);

        return $this->answer;
    }
}
