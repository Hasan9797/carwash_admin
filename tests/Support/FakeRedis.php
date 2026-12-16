<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Redis\Connections\Connection;

/**
 * Testlar uchun xotiradagi Redis: faqat PendingCarStore ishlatadigan buyruqlar.
 */
class FakeRedis extends Connection
{
    /** @var array<string, mixed> */
    private array $values = [];

    /** @var array<string, int> */
    private array $expiresAt = [];

    public function createSubscription($channels, \Closure $callback, $method = 'subscribe'): void {}

    public function hsetnx(string $key, string $field, string $value): int
    {
        if ($this->hget($key, $field) !== null) {
            return 0;
        }

        $this->values[$key][$field] = $value;

        return 1;
    }

    public function hset(string $key, string $field, string $value): void
    {
        $this->purge($key);
        $this->values[$key][$field] = $value;
    }

    public function hget(string $key, string $field): ?string
    {
        $this->purge($key);

        return $this->values[$key][$field] ?? null;
    }

    /**
     * @return array<string, string>
     */
    public function hgetall(string $key): array
    {
        $this->purge($key);

        return $this->values[$key] ?? [];
    }

    public function hdel(string $key, string $field): void
    {
        unset($this->values[$key][$field]);
    }

    public function setex(string $key, int $seconds, string $value): void
    {
        $this->values[$key] = $value;
        $this->expiresAt[$key] = now()->getTimestamp() + $seconds;
    }

    public function exists(string $key): int
    {
        $this->purge($key);

        return empty($this->values[$key]) ? 0 : 1;
    }

    public function expireat(string $key, int $timestamp): void
    {
        $this->expiresAt[$key] = $timestamp;
    }

    private function purge(string $key): void
    {
        if (isset($this->expiresAt[$key]) && $this->expiresAt[$key] <= now()->getTimestamp()) {
            unset($this->values[$key], $this->expiresAt[$key]);
        }
    }
}
