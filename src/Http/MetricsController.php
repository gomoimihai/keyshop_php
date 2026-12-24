<?php

declare(strict_types=1);

namespace App\Http;

use App\Infrastructure\Metrics\PurchaseMetrics;
use App\Infrastructure\Metrics\SystemMetrics;
use Prometheus\RenderTextFormat;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Prometheus calls this every few seconds. If Postgres or Redis is down it answers 500, which
 * Prometheus records as up = 0, and that raises an alert too.
 */
#[AsController]
final readonly class MetricsController
{
    public function __construct(
        private PurchaseMetrics $purchases,
        private SystemMetrics $system,
    ) {
    }

    #[Route('/metrics', methods: ['GET'])]
    public function __invoke(): Response
    {
        return new Response(
            new RenderTextFormat()->render([...$this->purchases->collect(), ...$this->system->collect()]),
            headers: ['Content-Type' => RenderTextFormat::MIME_TYPE],
        );
    }
}
