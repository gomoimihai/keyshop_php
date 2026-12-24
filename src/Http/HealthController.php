<?php

declare(strict_types=1);

namespace App\Http;

use App\Infrastructure\Health\HealthCheck;
use App\Infrastructure\Health\HealthCheckResult;
use App\Infrastructure\Health\HealthStatus;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
final readonly class HealthController
{
    /**
     * @param iterable<HealthCheck> $checks
     */
    public function __construct(
        #[AutowireIterator(HealthCheck::class)]
        private iterable $checks,
        private LoggerInterface $logger,
    ) {
    }

    #[Route('/health', methods: ['GET'])]
    public function __invoke(): JsonResponse
    {
        $overall = HealthStatus::Up;
        $results = [];

        foreach ($this->checks as $check) {
            $status = HealthStatus::Up;
            $startedAt = hrtime(true);

            try {
                $check->check();
            } catch (\Throwable $e) {
                // The reason goes to the log only: it can contain hosts and user names.
                $this->logger->error('Health check failed: {check}', ['check' => $check->name(), 'exception' => $e]);
                $status = $overall = HealthStatus::Down;
            }

            // After the catch, so that a failed check reports its duration too.
            $durationMs = intdiv(hrtime(true) - $startedAt, 1_000_000);
            $results[$check->name()] = new HealthCheckResult($status, $durationMs);
        }

        return new JsonResponse(
            ['status' => $overall, 'checks' => $results],
            HealthStatus::Up === $overall ? Response::HTTP_OK : Response::HTTP_SERVICE_UNAVAILABLE,
        );
    }
}
