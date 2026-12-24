<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * The secret a buyer pays for. It has no __toString(), and dumping it shows a placeholder,
 * so it cannot reach a log by accident. Reading it takes an explicit call to reveal().
 */
final readonly class KeyCode
{
    public function __construct(#[\SensitiveParameter] private string $value)
    {
        if ('' === $value) {
            throw new \InvalidArgumentException('A key code cannot be empty.');
        }
    }

    public function reveal(): string
    {
        return $this->value;
    }

    /**
     * @return array{value: string}
     */
    public function __debugInfo(): array
    {
        return ['value' => '[hidden]'];
    }
}
