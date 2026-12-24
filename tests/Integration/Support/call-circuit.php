<?php

declare(strict_types=1);

/*
 * One worker that tries a call through the shared circuit breaker.
 * Usage: php call-circuit.php <circuit name>
 */

use App\Infrastructure\CircuitBreaker\CircuitBreaker;
use App\Infrastructure\CircuitBreaker\CircuitOpen;
use App\Infrastructure\CircuitBreaker\CircuitSettings;
use App\Infrastructure\CircuitBreaker\RedisCircuitStorage;
use App\Kernel;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Dotenv\Dotenv;

require_once dirname(__DIR__, 3).'/vendor/autoload.php';

new Dotenv()->loadEnv(dirname(__DIR__, 3).'/.env', defaultEnv: 'test');

$arguments = $_SERVER['argv'] ?? null;
assert(is_array($arguments) && is_string($arguments[1] ?? null));

$kernel = new Kernel('test', true);
$kernel->boot();
/** @var ContainerInterface $services */
$services = $kernel->getContainer()->get('test.service_container'); // @phpstan-ignore symfonyContainer.serviceNotFound (test only)
$redis = $services->get(Redis::class); // @phpstan-ignore symfonyContainer.privateService (test container)
$connection = $services->get(Doctrine\DBAL\Connection::class); // @phpstan-ignore symfonyContainer.privateService (test container)
$breaker = new CircuitBreaker($arguments[1], new CircuitSettings(), new RedisCircuitStorage($redis), new NativeClock(), new NullLogger());

$redis->ping();
$connection->executeQuery('SELECT 1');
echo "ready\n";
$connection->executeQuery('SELECT pg_advisory_lock_shared(1)');

try {
    // Long enough for the other workers to arrive while this call is running.
    echo $breaker->call(static function (): string {
        usleep(300_000);

        return 'called';
    }, static fn (): bool => true);
} catch (CircuitOpen) {
    echo 'refused';
}
