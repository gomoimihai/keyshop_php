<?php

declare(strict_types=1);

namespace App\Http;

use App\Application\Bus\CommandBus;
use App\Application\Command\PlaceOrder;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\MapRequestHeader;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
final readonly class PlaceOrderController
{
    public function __construct(private CommandBus $commandBus)
    {
    }

    #[Route('/orders', methods: ['POST'], format: 'json')]
    public function __invoke(
        #[MapRequestHeader('idempotency-key')]
        string $idempotencyKey,
        #[MapRequestPayload]
        PlaceOrderRequest $request,
    ): JsonResponse {
        $orderId = $this->commandBus->execute(
            new PlaceOrder($idempotencyKey, $request->gameId, $request->buyerEmail),
        );

        return new JsonResponse(
            ['orderId' => $orderId],
            Response::HTTP_ACCEPTED,
            ['Location' => '/orders/'.$orderId],
        );
    }
}
