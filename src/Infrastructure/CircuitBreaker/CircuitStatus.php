<?php

declare(strict_types=1);

namespace App\Infrastructure\CircuitBreaker;

enum CircuitStatus: string
{
    /** Normal: calls go through, and failures in a row are counted. */
    case Closed = 'closed';
    /** Failing: calls are refused without being made. */
    case Open = 'open';
    /** Testing: one call, the probe, is let through to see if the service has recovered. */
    case HalfOpen = 'half_open';
}
