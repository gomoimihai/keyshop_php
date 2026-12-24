<?php

declare(strict_types=1);

namespace App\Http;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class PlaceOrderRequest
{
    public function __construct(
        #[Assert\Uuid]
        public string $gameId,
        #[Assert\NotBlank]
        #[Assert\Email]
        #[Assert\Length(max: 255)]
        public string $buyerEmail,
    ) {
    }
}
