<?php

declare(strict_types=1);

namespace App\Application\Query;

/**
 * The statuses a client can see: those of the order itself, plus "accepted".
 */
enum OrderViewStatus: string
{
    /** We returned 202, but the order has not reached the read model yet. */
    case Accepted = 'accepted';
    case Pending = 'pending';
    case Reserved = 'reserved';
    case Completed = 'completed';
    case Cancelling = 'cancelling';
    case Cancelled = 'cancelled';
}
