# Phase 3: commands, queries and the read model

## What was built

- Three Messenger buses: command, query and event.
- `POST /orders`: idempotent, returns 202 and the order ID.
- `GET /orders/{id}`: status, and the key once the order is completed.
- `GET /games` now reads `game_view`, which the `projector` container keeps up to date.

The purchase itself is still a stub: `CreateOrderPurchaseStarter` only creates the order.
Phase 5 replaces it with the Temporal workflow.

## Concepts, compared to NestJS

| Symfony | NestJS |
|---|---|
| Messenger with three buses | `CommandBus`, `QueryBus` and `EventBus` from `@nestjs/cqrs` |
| `#[AsMessageHandler(bus: ...)]` | `@CommandHandler()`, `@QueryHandler()` |
| Bus middleware (`validation`, `doctrine_transaction`) | No direct equivalent; an interceptor comes closest |
| Doctrine transport and `messenger:consume` | A BullMQ queue and its worker, but stored in Postgres |
| `#[MapRequestPayload]` | `@Body()` with a `ValidationPipe` |
| `exceptions:` in `framework.yaml` | An exception filter |

The buses exist because they behave differently: commands run in a transaction, queries do
not, and events are handled later by another process.

## How POST /orders stays idempotent

1. Insert the key with `ON CONFLICT DO NOTHING`, then read the row back. If two identical
   requests arrive together, Postgres makes the second wait for the first, and both read the
   same order ID.
2. Commit.
3. Only then start the purchase.

**If we crash between 2 and 3**, the client got no 202 and retries. The retry finds the same
order ID and starts the purchase again. That is why step 3 also runs for repeated requests,
and why starting twice must be harmless.

The same key with a different body returns 422: it is a client bug, and returning the old
order would hide it.

## The transactional outbox

Saving a change and publishing an event are normally two systems, and a crash in between
loses one of them. Here the queue is a table in the same database, so both are saved in one
transaction. `OutboxTest` rolls back a transaction and checks that the events are gone too.

Trade-off: the queue adds load to Postgres. A high-volume system would relay these rows to a
real broker, which Symfony's `outbox` option supports.

## Where the read model is stale

Between the commit and the projector's update, measured locally at about 10 ms:

| Endpoint | What the client may see | Why that is safe |
|---|---|---|
| `GET /games` | Stock that is already gone | Reserving checks the real stock |
| `GET /orders/{id}` | An older status, or `accepted` | The client asks again |

If the projector stops, both freeze but nothing is lost: the events wait in the table, and it
catches up after a restart. `ListGamesTest` shows the old value before the projector runs.

## Decisions and trade-offs

**Events name what changed, not the new value.** The projector copies the current state, so a
repeated or late event does no harm. Cost: it must read the write tables, so the read model
could not simply move to another service.

**The key is not in the read model.** `GET /orders/{id}` reads it from the real tables and
checks the real status again. The secret exists in one place, and a wrong read model cannot
reveal it early.

**Query handlers contain SQL directly**, with no repository. Reads have no business rules to
protect.

**`PlaceOrder` returns the order ID.** Strict CQRS says commands return nothing, but the
client needs the ID, and for a repeated request only the handler knows it.

**A repeated command for an existing order is ignored** (`addIfAbsent`), using plain SQL.
Doctrine's `persist()` would fail with a constraint error when two attempts overlap.

## A bug found on the way

After the `api` container was recreated, nginx returned 502 until it was restarted: it had
looked up the container's address only once. It now asks Docker's DNS again every 2 seconds.

## Known problem: the first install can fail on Docker Desktop

While testing fresh starts, 2 of 5 full starts failed. In the one that was captured, Composer
stopped with "No such file or directory" while unpacking onto the shared folder. The cause is
not known: it could not be reproduced reliably. The `setup` container now tries twice, and a
second run was shown to recover from an install that was killed halfway.
