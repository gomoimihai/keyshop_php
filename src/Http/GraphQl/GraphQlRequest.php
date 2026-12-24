<?php

declare(strict_types=1);

namespace App\Http\GraphQl;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class GraphQlRequest
{
    /**
     * @param array<string, mixed>|null $variables
     */
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 10_000)]
        public string $query,
        public ?array $variables = null,
        public ?string $operationName = null,
    ) {
    }
}
