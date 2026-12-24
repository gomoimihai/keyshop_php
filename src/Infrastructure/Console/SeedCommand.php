<?php

declare(strict_types=1);

namespace App\Infrastructure\Console;

use App\Domain\Event\StockChanged;
use App\Domain\Game;
use App\Domain\KeyCode;
use App\Domain\LicenseKey;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Uid\Uuid;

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
        #[Autowire(service: 'event.bus')]
        private MessageBusInterface $eventBus,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        if ($this->entityManager->getRepository(Game::class)->count() > 0) {
            $io->writeln('Games exist already, nothing to do.');

            return Command::SUCCESS;
        }

        $this->entityManager->wrapInTransaction($this->addGames(...));
        $io->writeln(\sprintf('Added %d games.', \count(self::GAMES)));

        return Command::SUCCESS;
    }

    private function addGames(): void
    {
        foreach (self::GAMES as [$title, $priceCents, $stock]) {
            $game = new Game(Uuid::v7()->toString(), $title, $priceCents);
            $this->entityManager->persist($game);

            for ($i = 0; $i < $stock; ++$i) {
                $code = new KeyCode(strtoupper(implode('-', str_split(bin2hex(random_bytes(10)), 5))));
                $this->entityManager->persist(new LicenseKey(Uuid::v7()->toString(), $game, $code));
            }

            $this->eventBus->dispatch(new StockChanged($game->id));
        }
    }
}
