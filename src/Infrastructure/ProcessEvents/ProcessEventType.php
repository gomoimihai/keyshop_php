<?php

declare(strict_types=1);

namespace App\Infrastructure\ProcessEvents;

enum ProcessEventType: string
{
    case RequestAccepted = 'request.accepted';
    case RequestRepeated = 'request.repeated';
    case WorkflowStarted = 'workflow.started';
    case WorkflowCompleted = 'workflow.completed';
    case WorkflowFailed = 'workflow.failed';
    case StepStarted = 'step.started';
    case StepSucceeded = 'step.succeeded';
    case StepFailed = 'step.failed';
    case StepRetrying = 'step.retrying';
    case CompensationStarted = 'compensation.started';
    case CompensationSucceeded = 'compensation.succeeded';
    case KeyLocked = 'key.locked';
    case ChargeRecognised = 'charge.recognised';
    case OutboxDelivered = 'outbox.delivered';
    case BreakerChanged = 'breaker.changed';
    case WorkerChanged = 'worker.changed';
    case ReadModelUpdated = 'read_model.updated';
}
