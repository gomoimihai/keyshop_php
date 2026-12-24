<?php

declare(strict_types=1);

namespace App\Http;

use App\Application\Port\GameCatalog;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
final readonly class ListGamesController
{
    public function __construct(private GameCatalog $games)
    {
    }

    #[Route('/games', methods: ['GET'])]
    public function __invoke(): JsonResponse
    {
        return new JsonResponse(['games' => $this->games->list()]);
    }
}
