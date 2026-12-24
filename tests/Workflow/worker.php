<?php

declare(strict_types=1);

/*
 * The worker for the workflow tests: the real workflow with scripted activities.
 */

use App\Infrastructure\Temporal\PurchaseWorkflow;
use App\Infrastructure\Temporal\TemporalPurchaseStarter;
use App\Tests\Workflow\PurchaseWorkflowTest;
use App\Tests\Workflow\ScriptedActivities;
use Temporal\WorkerFactory;

require_once dirname(__DIR__, 2).'/vendor/autoload.php';

$factory = WorkerFactory::create();
$factory->newWorker(TemporalPurchaseStarter::TASK_QUEUE)
    ->registerWorkflowTypes(PurchaseWorkflow::class)
    ->registerActivityImplementations(new ScriptedActivities(PurchaseWorkflowTest::redis()));
$factory->run();
