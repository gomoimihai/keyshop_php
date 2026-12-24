<?php

declare(strict_types=1);

namespace App\Http;

use App\Application\Bus\QueryBus;
use App\Application\Query\GetOrder;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

#[AsController]
final readonly class GetOrderController
{
    public function __construct(private QueryBus $queryBus)
    {
    }

    #[Route('/orders/{id}', requirements: ['id' => Requirement::UUID], methods: ['GET'], format: 'json')]
    public function __invoke(string $id): JsonResponse
    {
        return new JsonResponse(
            $this->queryBus->ask(new GetOrder($id)),
            // The body can contain a game key, so no cache may keep a copy.
            headers: ['Cache-Control' => 'no-store'],
        );
    }
}
