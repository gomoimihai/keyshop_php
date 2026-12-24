<?php

declare(strict_types=1);

namespace App\Application\Command;

use App\Application\Bus\Command;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @implements Command<string>
 */
final readonly class PlaceOrder implements Command
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 255)]
        public string $idempotencyKey,
        public string $gameId,
        public string $buyerEmail,
    ) {
    }

    /**
     * Tells a retry of the same request apart from a different request with the same key.
     */
    public function fingerprint(): string
    {
        return hash('sha256', $this->gameId."\n".$this->buyerEmail);
    }
}
