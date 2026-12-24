<?php

declare(strict_types=1);

namespace App\Application\Query;

use App\Application\Bus\Query;

/**
 * @implements Query<OrderDetails>
 */
final readonly class GetOrder implements Query
{
    public function __construct(public string $orderId)
    {
    }
}
