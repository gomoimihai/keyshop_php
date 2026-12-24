# Phase 2: domain, database, GET /games

## What was built

- Domain classes: `Game`, `Order`, `LicenseKey`, `KeyCode`, and the `OrderStatus` enum with
  its allowed transitions. None of them import Symfony or Doctrine.
- `ReserveKeyHandler`: gives one key to one order, safely under concurrency.
- `GET /games`: price and available stock, counted live. Phase 3 moves it to a read model.
- One migration, demo data, and a `migrate` container that prepares both databases.

## Concepts, compared to NestJS

| Symfony / Doctrine | NestJS / TypeORM |
|---|---|
| Doctrine ORM: changes to loaded objects are saved by one `flush()` (unit of work) | MikroORM works the same way. TypeORM saves each entity with `save()` |
| XML mapping, outside the class | Decorators on the entity |
| `public private(set)`: anyone reads, only the class writes | A private field with a public getter |
| `wrapInTransaction()` | `dataSource.transaction()` |
| Interface in `Application/Port`, class in `Infrastructure` | A provider token with `useClass` |
| `#[AsCommand]` console command | A `nest-commander` command |

With only one implementation of an interface, Symfony injects it without any configuration.
PHP interfaces exist at runtime, so there is no need for an injection token.

## How two buyers never get the same key

```sql
SELECT id FROM license_keys
WHERE game_id = :game AND order_id IS NULL
LIMIT 1 FOR UPDATE SKIP LOCKED
```

`FOR UPDATE` gives the row to one transaction. `SKIP LOCKED` makes the others take the next
free key at once, where they would otherwise wait.

There are two separate risks, and each has its own lock:

| Risk | Protection |
|---|---|
| Two orders take the same key | Row lock on the key |
| One order takes two keys, when a retry overlaps the first attempt | Row lock on the order, with a unique constraint as backstop |

**The proof.** `KeyReservationConcurrencyTest` starts 10 separate PHP processes for 3 keys. A
Postgres advisory lock releases them together, and each waits 200 ms before committing, so
they must overlap. The test was also run with each lock removed, and it failed both times:

- Without the key lock, all 10 buyers were told they had a key.
- Without the order lock, the unique constraint rejected the second key with an error.

## Decisions and trade-offs

**`order_id` is the only record of who owns a key.** There is no separate key status that
could disagree with it. In stock simply means `order_id IS NULL`.

**The buyer can be told "out of stock" slightly too early.** If the last key is locked by a
purchase that then fails, a second buyer is refused although the key returns a moment later.
Waiting for the lock would avoid that, but would make every buyer of that game queue.

**One raw SQL query.** Doctrine's query language has no `SKIP LOCKED`.

**The order keeps its own copy of the price**, so a later price change cannot alter it.

**`KeyCode` hides itself.** It has no `__toString()`, and `print_r`, `var_dump` and
`json_encode` do not show the value. Getting it takes a call to `reveal()`, which is easy to
find in a review. Codes are stored unencrypted, which real production should not do.

**Prices are integer cents, in one currency.** Floats cannot represent most cent values
exactly.

**Tests empty the tables instead of rolling back.** The concurrency test uses other
processes, and those only see committed rows.
