<?php

declare(strict_types=1);

/*
 * Executes one command as a separate process, with its own database connection.
 * Usage: php execute-command.php <base64 of a serialized command>
 */

use App\Application\Bus\Command;
use App\Application\Bus\CommandBus;
use App\Kernel;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Container\ContainerInterface;
use Symfony\Component\Dotenv\Dotenv;

require_once dirname(__DIR__, 3).'/vendor/autoload.php';

new Dotenv()->loadEnv(dirname(__DIR__, 3).'/.env', defaultEnv: 'test');

$arguments = $_SERVER['argv'] ?? null;
assert(is_array($arguments) && is_string($arguments[1] ?? null));
$command = unserialize((string) base64_decode($arguments[1], true));
assert($command instanceof Command);

$kernel = new Kernel('test', true);
$kernel->boot();
/** @var ContainerInterface $services */
$services = $kernel->getContainer()->get('test.service_container'); // @phpstan-ignore symfonyContainer.serviceNotFound (test only)
$commandBus = $services->get(CommandBus::class); // @phpstan-ignore symfonyContainer.privateService (test container)
$entityManager = $services->get(EntityManagerInterface::class); // @phpstan-ignore symfonyContainer.privateService (test container)

// The starting line: the test holds this lock until every process is ready.
$entityManager->getConnection()->executeQuery('SELECT 1');
echo "ready\n";
$entityManager->getConnection()->executeQuery('SELECT pg_advisory_lock_shared(1)');

try {
    $result = $entityManager->wrapInTransaction(static function () use ($commandBus, $command): mixed {
        $result = $commandBus->execute($command);
        // Stay between "work done" and "commit", so that the processes truly overlap. Without
        // correct locking, this makes them collide every time, not just sometimes.
        usleep(200_000);

        return $result;
    });
    echo is_string($result) ? $result : 'done';
} catch (DomainException $e) {
    echo $e::class;
}
