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
        return $this->runScriptInParallel($connection, 'execute-command.php', array_map(
            static fn (Command $command): string => base64_encode(serialize($command)),
            $commands,
        ));
    }

    /**
     * @param list<string> $arguments one process is started per argument
     *
     * @return list<string> what each process printed
     */
    private function runScriptInParallel(Connection $connection, string $script, array $arguments): array
    {
        $connection->executeQuery('SELECT pg_advisory_lock(1)');

        $processes = array_map(static function (string $argument) use ($script): Process {
            $process = new Process(['php', __DIR__.'/'.$script, $argument], timeout: 20);
            $process->start();

            return $process;
        }, $arguments);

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
