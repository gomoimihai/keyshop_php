<?php

declare(strict_types=1);

namespace App\Infrastructure\Doctrine;

use App\Application\Port\GameRepository;
use App\Domain\Exception\GameNotFound;
use App\Domain\Game;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineGameRepository implements GameRepository
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function get(string $gameId): Game
    {
        return $this->entityManager->find(Game::class, $gameId) ?? throw GameNotFound::withId($gameId);
    }
}
