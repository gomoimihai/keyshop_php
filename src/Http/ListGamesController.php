<?php

declare(strict_types=1);

namespace App\Http;

use App\Application\Bus\QueryBus;
use App\Application\Query\ListGames;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
final readonly class ListGamesController
{
    public function __construct(private QueryBus $queryBus)
    {
    }

    #[Route('/games', methods: ['GET'], format: 'json')]
    public function __invoke(): JsonResponse
    {
        return new JsonResponse(['games' => $this->queryBus->ask(new ListGames())]);
    }
}
