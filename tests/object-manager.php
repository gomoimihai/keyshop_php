<?php

declare(strict_types=1);

// Gives PHPStan the real mapping, so that it can check it against the property types.

use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;

require_once dirname(__DIR__).'/vendor/autoload.php';

new Dotenv()->bootEnv(dirname(__DIR__).'/.env');

$kernel = new Kernel('dev', true);
$kernel->boot();

$registry = $kernel->getContainer()->get('doctrine');

return $registry->getManager();
