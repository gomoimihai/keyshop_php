<?php

declare(strict_types=1);

namespace App\Http\Dev;

use App\Application\Bus\CommandBus;
use App\Application\Command\AddGame;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\EnumRequirement;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Controls for the visualizer. Without DEMO_CONTROLS_ENABLED=1, these routes answer 404.
 */
#[AsController]
#[Route('/dev', condition: "env('DEMO_CONTROLS_ENABLED') === '1'", format: 'json')]
final readonly class DevController
{
    /**
     * @param HttpClientInterface $paymentClient the client named "payment.client"
     */
    public function __construct(
        private HttpClientInterface $paymentClient,
        private CommandBus $commandBus,
    ) {
    }

    /**
     * Also tells the visualizer whether the controls exist. Null if the rates were mixed by hand.
     */
    #[Route('/scenario', methods: ['GET'])]
    public function current(): JsonResponse
    {
        /** @var array{rates: array<string, int>} $config */
        $config = $this->paymentClient->request('GET', '/config')->toArray();
        $outcome = array_search(100, $config['rates'], true);

        return new JsonResponse(['scenario' => false === $outcome ? null : $outcome]);
    }

    #[Route('/scenario/{scenario}', requirements: ['scenario' => new EnumRequirement(Scenario::class)], methods: ['PUT'])]
    public function choose(Scenario $scenario): JsonResponse
    {
        $this->paymentClient
            ->request('PUT', '/config', ['json' => ['rates' => [$scenario->value => 100]]])
            ->getContent();

        return new JsonResponse(['scenario' => $scenario->value]);
    }

    /**
     * A new game with a single key, for ten buyers who all want it.
     */
    #[Route('/last-key', methods: ['POST'])]
    public function lastKey(): JsonResponse
    {
        return $this->gameCreated(new AddGame('Last Key Standing', 999, keys: 1));
    }

    #[Route('/restock', methods: ['POST'])]
    public function restock(): JsonResponse
    {
        return $this->gameCreated(new AddGame('Neon Drift', 1999, keys: 50));
    }

    private function gameCreated(AddGame $command): JsonResponse
    {
        return new JsonResponse(['gameId' => $this->commandBus->execute($command)], Response::HTTP_CREATED);
    }
}
