<?php

declare(strict_types=1);

namespace App\Http;

use App\Infrastructure\ProcessEvents\ProcessEventStore;
use App\Infrastructure\ProcessEvents\ProcessEventType;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

/**
 * The history for the visualizer. Live events arrive through the Mercure hub.
 */
#[AsController]
final readonly class ProcessEventsController
{
    public function __construct(private ProcessEventStore $events)
    {
    }

    #[Route('/orders/{id}/events', requirements: ['id' => Requirement::UUID], methods: ['GET'], format: 'json')]
    public function ofOrder(string $id): JsonResponse
    {
        return new JsonResponse($this->events->ofOrder($id), headers: ['Cache-Control' => 'no-store']);
    }

    /**
     * What the breaker and the worker are doing now, as their most recent events.
     */
    #[Route('/system/events', methods: ['GET'], format: 'json')]
    public function ofSystem(): JsonResponse
    {
        return new JsonResponse(array_values(array_filter([
            $this->events->latest(ProcessEventType::BreakerChanged),
            $this->events->latest(ProcessEventType::WorkerChanged),
        ])), headers: ['Cache-Control' => 'no-store']);
    }
}
