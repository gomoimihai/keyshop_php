<?php

declare(strict_types=1);

/*
 * One buyer, as a separate process with its own database connection.
 * Usage: php reserve-key.php <order-id>
 */

use App\Application\Command\ReserveKey;
use App\Application\Command\ReserveKeyHandler;
use App\Domain\Exception\OutOfStock;
use App\Infrastructure\Doctrine\DoctrineLicenseKeyRepository;
use App\Infrastructure\Doctrine\DoctrineOrderRepository;
use App\Kernel;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Dotenv\Dotenv;

require_once dirname(__DIR__, 3).'/vendor/autoload.php';

new Dotenv()->loadEnv(dirname(__DIR__, 3).'/.env', defaultEnv: 'test');

$arguments = $_SERVER['argv'] ?? null;
assert(is_array($arguments) && is_string($arguments[1] ?? null));

$kernel = new Kernel('test', false);
$kernel->boot();
$registry = $kernel->getContainer()->get('doctrine');
$entityManager = $registry->getManager();
assert($entityManager instanceof EntityManagerInterface);

$handler = new ReserveKeyHandler(
    new DoctrineOrderRepository($entityManager),
    new DoctrineLicenseKeyRepository($entityManager),
);

// The starting line: the test holds this lock until every buyer is ready.
$connection = $entityManager->getConnection();
$connection->executeQuery('SELECT 1');
echo "ready\n";
$connection->executeQuery('SELECT pg_advisory_lock_shared(1)');

try {
    $entityManager->wrapInTransaction(static function () use ($handler, $arguments): void {
        $handler(new ReserveKey($arguments[1]));
        // Stay between "key chosen" and "commit", so that the buyers truly overlap. Without
        // correct locking, this makes them choose the same key every time, not just sometimes.
        usleep(200_000);
    });
    echo "reserved\n";
} catch (OutOfStock) {
    echo "out of stock\n";
}
