<?php

declare(strict_types=1);

namespace App\Domain;

enum OrderStatus: string
{
    case Pending = 'pending';
    case Reserved = 'reserved';
    case Completed = 'completed';
    case Cancelling = 'cancelling';
    case Cancelled = 'cancelled';

    public function canBecome(self $next): bool
    {
        return match ($this) {
            self::Pending => self::Reserved === $next || self::Cancelling === $next,
            self::Reserved => self::Completed === $next || self::Cancelling === $next,
            self::Cancelling => self::Cancelled === $next,
            self::Completed, self::Cancelled => false,
        };
    }
}
