<?php

declare(strict_types=1);

namespace PaymentProvider;

/**
 * What the "bank" remembers. One row per idempotency key, so a key can be charged only once.
 *
 * @phpstan-type Charge array{status: string, amount_cents: int}
 */
final readonly class Ledger
{
    private \PDO $db;

    public function __construct(string $file)
    {
        $this->db = new \PDO('sqlite:'.$file, options: [\PDO::ATTR_TIMEOUT => 5]);
        $this->db->exec('PRAGMA journal_mode = WAL');
        $this->db->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS charges (
                key TEXT PRIMARY KEY,
                status TEXT NOT NULL,
                amount_cents INTEGER NOT NULL
            )
            SQL);
        $this->db->exec('CREATE TABLE IF NOT EXISTS config (id INTEGER PRIMARY KEY CHECK (id = 1), json TEXT NOT NULL)');
    }

    /**
     * @return Charge|null
     */
    public function find(string $key): ?array
    {
        $statement = $this->db->prepare('SELECT status, amount_cents FROM charges WHERE key = ?');
        $statement->execute([$key]);

        /** @var Charge|false $charge */
        $charge = $statement->fetch(\PDO::FETCH_ASSOC);

        return false === $charge ? null : $charge;
    }

    /**
     * Records the outcome unless the key already has one.
     *
     * @return Charge what is recorded now, which may be an earlier outcome
     */
    public function record(string $key, string $status, int $amountCents): array
    {
        $this->db
            ->prepare('INSERT INTO charges (key, status, amount_cents) VALUES (?, ?, ?) ON CONFLICT (key) DO NOTHING')
            ->execute([$key, $status, $amountCents]);

        return $this->find($key) ?? throw new \LogicException('The charge was just recorded.');
    }

    /**
     * Refunds a charge. If the key was never charged, it is marked as voided, so that a charge
     * request that is still on its way cannot take the money afterwards.
     *
     * @return Charge
     */
    public function refund(string $key): array
    {
        $this->db->prepare(<<<'SQL'
            INSERT INTO charges (key, status, amount_cents) VALUES (?, 'voided', 0)
            ON CONFLICT (key) DO UPDATE SET status = 'refunded' WHERE status = 'succeeded'
            SQL)->execute([$key]);

        return $this->find($key) ?? throw new \LogicException('The charge was just recorded.');
    }

    public function config(): Config
    {
        $statement = $this->db->prepare('SELECT json FROM config');
        $statement->execute();
        $json = $statement->fetchColumn();

        return \is_string($json) ? Config::fromJson($json) : new Config();
    }

    public function saveConfig(Config $config): void
    {
        $this->db
            ->prepare('INSERT INTO config (id, json) VALUES (1, ?) ON CONFLICT (id) DO UPDATE SET json = excluded.json')
            ->execute([json_encode($config, \JSON_THROW_ON_ERROR)]);
    }
}
