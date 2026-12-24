<?php

declare(strict_types=1);

namespace App\Http\Dev;

/**
 * How the fake payment provider behaves. The names are the provider's own outcomes.
 */
enum Scenario: string
{
    case Success = 'success';
    case Declined = 'declined';
    case ProviderDown = 'error';
    case Slow = 'slow';
    case ChargedTimeout = 'chargedTimeout';
}
