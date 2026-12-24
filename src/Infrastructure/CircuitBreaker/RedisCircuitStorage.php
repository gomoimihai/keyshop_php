<?php

declare(strict_types=1);

namespace App\Infrastructure\CircuitBreaker;

use Psr\Cache\InvalidArgumentException;

final readonly class RedisCircuitStorage implements CircuitStorage
{
    /**
     * Redis runs a script as one step, so nothing can change between the comparison and the
     * write. A missing key means closed.
     */
    private const string REPLACE = <<<'LUA'
        if (redis.call('GET', KEYS[1]) or ARGV[3]) ~= ARGV[1] then
            return 0
        end
        redis.call('SET', KEYS[1], ARGV[2])
        return 1
        LUA;

    public function __construct(private \Redis $redis)
    {
    }

    public function load(string $name): CircuitState
    {
        try {
            $value = $this->redis->get($this->key($name));
        } catch (\RedisException|InvalidArgumentException $e) {
            throw new CircuitStorageFailed('Cannot read the circuit.', previous: $e);
        }

        return \is_string($value) ? CircuitState::fromString($value) : CircuitState::closed();
    }

    public function replace(string $name, CircuitState $expected, CircuitState $next): bool
    {
        try {
            $result = $this->redis->eval(
                self::REPLACE,
                [$this->key($name), $expected->toString(), $next->toString(), CircuitState::closed()->toString()],
                1,
            );
        } catch (\RedisException|InvalidArgumentException $e) {
            throw new CircuitStorageFailed('Cannot save the circuit.', previous: $e);
        }

        return 1 === $result;
    }

    private function key(string $name): string
    {
        return 'circuit:'.$name;
    }
}
