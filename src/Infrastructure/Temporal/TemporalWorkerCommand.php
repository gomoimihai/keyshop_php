<?php

declare(strict_types=1);

namespace App\Infrastructure\Temporal;

use App\Infrastructure\ProcessEvents\ReportActivities;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Service\ResetInterface;
use Temporal\Interceptor\SimplePipelineProvider;
use Temporal\WorkerFactory;

/**
 * RoadRunner starts this several times and passes work to it over stdin and stdout, so it
 * must never print anything to stdout.
 */
#[AsCommand('app:temporal-worker', 'Runs purchase workflows and activities. Started by RoadRunner.')]
final readonly class TemporalWorkerCommand
{
    public function __construct(
        private DefaultPurchaseActivities $activities,
        private ReportActivities $reportActivities,
        #[Autowire(service: 'services_resetter')]
        private ResetInterface $services,
        private Connection $connection,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(): int
    {
        $factory = WorkerFactory::create();

        $interceptors = new SimplePipelineProvider([$this->reportActivities]);
        $factory->newWorker(TemporalPurchaseStarter::TASK_QUEUE, interceptorProvider: $interceptors, logger: $this->logger)
            ->registerWorkflowTypes(PurchaseWorkflow::class)
            ->registerActivityImplementations($this->activities)
            ->registerActivityFinalizer($this->cleanUp(...));

        return $factory->run();
    }

    /**
     * Runs after every activity. This process lives for a long time, unlike an FPM request, so
     * old entities or a broken connection would otherwise reach the next purchase.
     */
    private function cleanUp(): void
    {
        $this->services->reset();
        $this->connection->close();
    }
}
