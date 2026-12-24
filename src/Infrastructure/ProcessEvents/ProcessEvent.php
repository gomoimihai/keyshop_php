<?php

declare(strict_types=1);

namespace App\Infrastructure\ProcessEvents;

use Symfony\Component\Uid\Uuid;

/**
 * One thing that happened during a purchase, for the visualizer. It has no field for free text,
 * so neither a game key nor an error message can end up in it.
 */
final readonly class ProcessEvent
{
    private const string NAMESPACE = '6f1c2c1e-7f0a-4c57-9d0e-3b1f5f0f6a11';

    public \DateTimeImmutable $occurredAt;

    /**
     * @param string|null $orderId null for the breaker and the worker, which serve all orders
     * @param string|null $status  a short code, such as "card_declined" or "open"
     */
    private function __construct(
        public string $id,
        public ProcessEventType $type,
        public ?string $orderId = null,
        public ?string $step = null,
        public ?int $attempt = null,
        public ?int $maxAttempts = null,
        public ?string $status = null,
        public ?int $durationMs = null,
        public ?\DateTimeImmutable $nextAttemptAt = null,
    ) {
        $this->occurredAt = new \DateTimeImmutable();
    }

    /**
     * The id depends only on what happened, so reporting the same thing twice stores it once.
     */
    public static function ofPurchase(
        ProcessEventType $type,
        string $orderId,
        ?string $step = null,
        ?int $attempt = null,
        ?int $maxAttempts = null,
        ?string $status = null,
        ?int $durationMs = null,
        ?\DateTimeImmutable $nextAttemptAt = null,
    ): self {
        $id = Uuid::v5(Uuid::fromString(self::NAMESPACE), implode(':', [$orderId, $type->value, $step, $attempt]));

        return new self($id->toString(), $type, $orderId, $step, $attempt, $maxAttempts, $status, $durationMs, $nextAttemptAt);
    }

    public static function readModelUpdated(string $orderId, string $status): self
    {
        return new self(Uuid::v7()->toString(), ProcessEventType::ReadModelUpdated, $orderId, status: $status);
    }

    public static function breakerChanged(string $status): self
    {
        return new self(Uuid::v7()->toString(), ProcessEventType::BreakerChanged, status: $status);
    }

    public static function workerChanged(string $status): self
    {
        return new self(Uuid::v7()->toString(), ProcessEventType::WorkerChanged, status: $status);
    }
}
