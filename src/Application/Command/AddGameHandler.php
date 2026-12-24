<?php

declare(strict_types=1);

namespace App\Application\Command;

use App\Domain\Event\StockChanged;
use App\Domain\Game;
use App\Domain\KeyCode;
use App\Domain\LicenseKey;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Uid\Uuid;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class AddGameHandler
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        #[Autowire(service: 'event.bus')]
        private MessageBusInterface $eventBus,
    ) {
    }

    public function __invoke(AddGame $command): string
    {
        $game = new Game(Uuid::v7()->toString(), $command->title, $command->priceCents);
        $this->entityManager->persist($game);

        for ($i = 0; $i < $command->keys; ++$i) {
            $code = new KeyCode(strtoupper(implode('-', str_split(bin2hex(random_bytes(10)), 5))));
            $this->entityManager->persist(new LicenseKey(Uuid::v7()->toString(), $game, $code));
        }

        $this->eventBus->dispatch(new StockChanged($game->id));

        return $game->id;
    }
}
