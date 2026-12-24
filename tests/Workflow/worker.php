<?php

declare(strict_types=1);

/*
 * The worker for the workflow tests: the real workflow with scripted activities. Events are
 * reported for real, but .env.test points to a Mercure hub that does not exist. So all of these
 * tests also show that a purchase does not need the hub.
 */

use App\Infrastructure\Temporal\PurchaseWorkflow;
use App\Infrastructure\Temporal\TemporalPurchaseStarter;
use App\Tests\Workflow\PurchaseWorkflowTest;
use App\Tests\Workflow\ScriptedActivities;
use Symfony\Component\Dotenv\Dotenv;
use Temporal\Interceptor\SimplePipelineProvider;
use Temporal\WorkerFactory;

require_once dirname(__DIR__, 2).'/vendor/autoload.php';

new Dotenv()->bootEnv(dirname(__DIR__, 2).'/.env', 'test');
$interceptors = new SimplePipelineProvider([PurchaseWorkflowTest::reportActivities()]);

$factory = WorkerFactory::create();
$factory->newWorker(TemporalPurchaseStarter::TASK_QUEUE, interceptorProvider: $interceptors)
    ->registerWorkflowTypes(PurchaseWorkflow::class)
    ->registerActivityImplementations(new ScriptedActivities(PurchaseWorkflowTest::redis()));
$factory->run();
