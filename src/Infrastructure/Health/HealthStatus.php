<?php

declare(strict_types=1);

namespace App\Infrastructure\Health;

enum HealthStatus: string
{
    case Up = 'up';
    case Down = 'down';
}
