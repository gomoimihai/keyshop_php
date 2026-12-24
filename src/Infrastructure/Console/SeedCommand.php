<?php

declare(strict_types=1);

namespace App\Infrastructure\Console;

use App\Application\Bus\CommandBus;
use App\Application\Command\AddGame;
use App\Domain\Game;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:seed', 'Add demo games and keys. Does nothing if there are games already.')]
final readonly class SeedCommand
{
    private const array GAMES = [
        ['Neon Drift', 1999, 25],
        ['Hollow Station', 2999, 10],
        ['Paper Kingdoms', 1499, 5],
        ['Last Key Standing', 999, 1],
    ];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private CommandBus $commandBus,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        if ($this->entityManager->getRepository(Game::class)->count() > 0) {
            $io->writeln('Games exist already, nothing to do.');

            return Command::SUCCESS;
        }

        foreach (self::GAMES as [$title, $priceCents, $keys]) {
            $this->commandBus->execute(new AddGame($title, $priceCents, $keys));
        }
        $io->writeln(\sprintf('Added %d games.', \count(self::GAMES)));

        return Command::SUCCESS;
    }
}
