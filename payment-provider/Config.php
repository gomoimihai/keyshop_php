<?php

declare(strict_types=1);

namespace PaymentProvider;

/**
 * How the provider behaves. The rates are percentages and must add up to 100.
 */
final readonly class Config
{
    private const array OUTCOMES = ['success', 'declined', 'error', 'slow', 'chargedTimeout'];

    /** @var array<string, int> */
    public array $rates;

    /**
     * @param array<mixed> $rates outcomes that are left out get 0
     */
    public function __construct(array $rates = ['success' => 100], public int $slowMs = 2000, public int $timeoutMs = 6000)
    {
        if ([] !== array_diff(array_keys($rates), self::OUTCOMES)) {
            throw new \InvalidArgumentException('Known outcomes: '.implode(', ', self::OUTCOMES).'.');
        }

        $complete = [];
        foreach (self::OUTCOMES as $outcome) {
            $rate = $rates[$outcome] ?? 0;
            if (!\is_int($rate) || $rate < 0) {
                throw new \InvalidArgumentException('A rate must be a whole number from 0 to 100.');
            }
            $complete[$outcome] = $rate;
        }

        if (100 !== array_sum($complete)) {
            throw new \InvalidArgumentException('The rates must add up to 100.');
        }

        $this->rates = $complete;
    }

    public static function fromJson(string $json): self
    {
        $data = json_decode($json, true);
        if (!\is_array($data) || !\is_array($data['rates'] ?? null)) {
            throw new \InvalidArgumentException('Expected {"rates": {"success": 100}}.');
        }

        $slowMs = $data['slowMs'] ?? 2000;
        $timeoutMs = $data['timeoutMs'] ?? 6000;
        if (!\is_int($slowMs) || !\is_int($timeoutMs) || $slowMs < 0 || $timeoutMs < 0) {
            throw new \InvalidArgumentException('slowMs and timeoutMs must be whole numbers.');
        }

        return new self($data['rates'], $slowMs, $timeoutMs);
    }

    public function pickOutcome(): string
    {
        $roll = random_int(1, 100);
        foreach ($this->rates as $outcome => $rate) {
            $roll -= $rate;
            if ($roll <= 0) {
                return $outcome;
            }
        }

        throw new \LogicException('The rates add up to 100.');
    }
}
