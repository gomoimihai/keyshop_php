<?php

declare(strict_types=1);

namespace App\Infrastructure\Temporal;

use App\Application\Port\PurchaseStarter;
use Temporal\Client\WorkflowClientInterface;
use Temporal\Client\WorkflowOptions;
use Temporal\Common\IdReusePolicy;
use Temporal\Common\WorkflowIdConflictPolicy;
use Temporal\Exception\Client\WorkflowExecutionAlreadyStartedException;

final readonly class TemporalPurchaseStarter implements PurchaseStarter
{
    public const string TASK_QUEUE = 'purchase';

    public function __construct(private WorkflowClientInterface $client)
    {
    }

    public function start(string $orderId, string $gameId, string $buyerEmail): void
    {
        $workflow = $this->client->newWorkflowStub(
            PurchaseWorkflow::class,
            WorkflowOptions::new()
                ->withTaskQueue(self::TASK_QUEUE)
                // One workflow per order: Temporal refuses a second one with the same id.
                ->withWorkflowId($orderId)
                ->withWorkflowIdConflictPolicy(WorkflowIdConflictPolicy::UseExisting)
                ->withWorkflowIdReusePolicy(IdReusePolicy::RejectDuplicate),
        );

        try {
            $this->client->start($workflow, new PurchaseInput($orderId, $gameId, $buyerEmail));
        } catch (WorkflowExecutionAlreadyStartedException) {
            // Started by an earlier request, and finished already.
        }
    }
}
