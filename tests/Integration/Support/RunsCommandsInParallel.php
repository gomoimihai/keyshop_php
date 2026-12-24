<?php

declare(strict_types=1);

namespace App\Tests\Integration\Support;

use App\Application\Bus\Command;
use Doctrine\DBAL\Connection;
use Symfony\Component\Process\Process;

trait RunsCommandsInParallel
{
    /**
     * Starts one process per command and releases them all at the same moment.
     *
     * @param list<Command<mixed>> $commands
     *
     * @return list<string> for each command: its result, "done", or the class of the domain error
     */
    private function runInParallel(Connection $connection, array $commands): array
    {
        $connection->executeQuery('SELECT pg_advisory_lock(1)');

        $processes = array_map(static function (Command $command): Process {
            $process = new Process(
                ['php', __DIR__.'/execute-command.php', base64_encode(serialize($command))],
                timeout: 20,
            );
            $process->start();

            return $process;
        }, $commands);

        foreach ($processes as $process) {
            $process->waitUntil(static fn (string $type, string $output): bool => str_contains($output, 'ready'));
        }

        $connection->executeQuery('SELECT pg_advisory_unlock(1)');

        return array_map(static function (Process $process): string {
            self::assertSame(0, $process->wait(), $process->getErrorOutput());

            return trim(str_replace('ready', '', $process->getOutput()));
        }, $processes);
    }
}
