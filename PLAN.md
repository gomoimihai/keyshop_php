# Plan

Status: **phase 7 done**. This was the last planned phase.

## Versions

Checked on 2026-12-24 by resolving and installing the PHP dependencies on PHP 8.5.

| Part | Version | Notes |
|---|---|---|
| PHP | 8.5 | From Alpine 3.24 packages, see below |
| Symfony | 8.2 | |
| Doctrine | ORM 3.8, DBAL 4.6 | |
| Temporal PHP SDK | 2.22 | Installs cleanly with PHP 8.5 and Symfony 8.2 |
| RoadRunner | 3.5 | |
| PHPUnit / PHPStan / PHP-CS-Fixer | 13.5 / 2.4 / 3.95 | |
| PostgreSQL / Redis | 17 / 8 | Postgres 19.0 exists, but is a brand new major version |
| Mercure hub | 1.1 | |
| React / Vite / Tailwind / Motion | 19 / 8 / 4 / 15 | |
| TypeScript | **6.0, not 7** | `typescript-eslint` 8.77 only supports TypeScript below 6.1 |

**Why Alpine's PHP and not the official `php:8.5` image.** The Temporal *client* needs
`ext-grpc`. On the official image that means compiling it: my attempt ran for 12 minutes and
then ran out of memory on an 8 GB Docker VM. Alpine ships it prebuilt, and the image builds in
seconds. The cost: Alpine can trail by a PHP patch release (8.5.13 today, against 8.5.14).

## Containers

| Service | Role | NestJS/Node comparison |
|---|---|---|
| `nginx` + `api` (PHP-FPM) | HTTP API | FPM gives each request a fresh application state, unlike one long-lived Node process |
| `worker` (RoadRunner) | Runs workflows and activities | Closest to a Node worker: long-lived, so leaked state matters |
| `projector` | `messenger:consume`, updates the read model | A BullMQ consumer |
| `postgres`, `redis` | Data and outbox / breaker state | |
| `temporal` | Dev server with its web UI | |
| `payment` | Fake payment provider, plain PHP and SQLite | |
| `setup` | One-shot: `composer install`, then exits | An `npm ci` step |
| `migrate` | One-shot: migrations and seed, then exits | |
| `mercure` | Holds the browsers' live connections | A separate socket server |
| `ui` | nginx with the built page. Passes `/api` and the live events on | |
| `prometheus` | Reads `/metrics` and checks the alert rules | |
| `worker-watch` | Reports when the worker stops or starts | |

## Code layout

```
src/Domain/          Entities, enums, rules. No framework imports
src/Application/     Commands, queries, handlers, ports (interfaces)
src/Infrastructure/  Doctrine, Redis, payment client, Temporal, Mercure
src/Http/            Controllers and request DTOs
payment-provider/    The fake provider
ui/                  The visualizer
phpstan/             Our own static analysis rules
```

Doctrine mapping lives outside the domain classes, in XML. Nest's TypeORM decorators put
mapping on the entity; Doctrine lets us keep them apart.

## Key design decisions

### Placing an order

`POST /orders` with `{ gameId, buyerEmail }` and an `Idempotency-Key` header:

1. Insert `(idempotency_key, request_hash, order_id)` with `ON CONFLICT DO NOTHING`, then
   read the row back. Concurrent duplicates therefore agree on one order ID.
2. Start the workflow with the order ID as its workflow ID. "Already started" is success.
3. Return 202 and the order ID.

Postgres and Temporal cannot share a transaction. If we crash between steps 1 and 2, the
client has no 202, retries with the same key, gets the same order ID, and step 2 runs again.
The same key with a different body returns 422.

The workflow creates the order row, so a `GET` right after the 202 may find none. If the
request is known but not yet projected, we return status `accepted` instead of a 404.

### One key, one buyer

`SELECT ... FOR UPDATE SKIP LOCKED LIMIT 1` picks a free key, so each key is handed to one
transaction at a time and buyers do not queue behind each other. The order row is locked too,
so overlapping retries of one order run in turn. The unique constraint on
`license_keys.order_id` is the backstop for that second case only: it stops one order holding
two keys. It cannot stop two orders overwriting each other on the same key. The row lock does.
Trade-off: if the last key is locked by a purchase that then rolls back, another buyer may be
told "out of stock" although the key becomes free a moment later. We never oversell.

### The saga

| Step | Compensation | Start-to-close | Retries |
|---|---|---|---|
| Create order | Cancel order | 5 s | 5 attempts, 0.5 s doubling, max 10 s |
| Reserve key | Release key | 5 s | Same. Out of stock is not retryable |
| Charge buyer | Refund | 10 s (HTTP timeout 3 s) | 5 attempts, 1 s doubling, max 10 s. Declined is not retryable |
| Reveal key and complete | None, irreversible | 10 s | Unlimited, max 30 s between tries |
| All compensations | | 10 s | Unlimited, max 30 s between tries |

- Completing is the point of no return. After the charge succeeds we go forward until it
  works, so it is neither limited nor compensated.
- Compensations retry without limit. If the provider is down, the refund waits for it, because
  giving up could mean keeping the buyer's money.
- **A timed-out step can still run after its compensation.** Reverse order alone does not
  solve this, so each compensation leaves a marker that blocks the late step:
  - Release moves the order to `cancelling`, and reserve only accepts `pending`.
  - Cancel writes a `cancelled` row even if none exists, so a late create does nothing.
  - Refunding an unknown payment key makes the provider reject a later charge with that key.
- Statuses: `pending`, `reserved`, `completed`, `cancelling`, `cancelled`.

### Circuit breaker and Temporal retries

State lives in Redis, so all workers share it. The rules are plain PHP without I/O. Each
change is saved only if the state is still the one that was read, and otherwise computed
again (compare-and-swap, a four-line Lua script). So transitions are atomic across workers. It opens after 3 consecutive failures, stays open for 10 s, then lets one probe
through (half-open).

- They have different jobs. Temporal retries **one order**; the breaker protects
  **the provider** from all orders at once.
- Without coordination, an open breaker would burn an order's 5 attempts in seconds. So an
  open breaker throws a retryable failure whose `nextRetryDelay` is the time left until the
  breaker half-opens. Temporal then waits exactly that long.
- A bounced call still counts as one attempt. That is acceptable: it caps how long a buyer waits.
- The payment client does no retries of its own. Two retry layers would multiply.
- Timeouts and 5xx count as failures. A declined card counts as a success: the provider worked.
- If Redis is down, calls go through. Losing protection is better than stopping sales.

### CQRS and staleness

Three Messenger buses: command, query and event. Like `@nestjs/cqrs`, but with middleware
per bus; the command bus wraps each handler in a database transaction.

Events go to Messenger's Doctrine transport on the same connection, so the event and the
change commit together: a transactional outbox without a broker. Symfony 8.2's new `outbox`
option adds a relay to a second broker, which we do not have.

- The projector may see an event twice, late or out of order. So events only say *what*
  changed ("stock of game X"), and the projector copies the current state. There is nothing
  to add up wrongly and no version number to compare.
- **Stale window:** between the commit and the projector's update, `GET /games` can show a
  key that is already gone. Reserving reads the real table, so the worst case is a cancelled
  order, never a double sale.
- The key is not copied into the read model. `GET /orders/{id}` reads it from `license_keys`,
  only for a completed order. This is one deliberate exception to "queries read the read
  model", to keep the secret in one place.

### Known limit: no auth

Anyone with an order ID can read its key once completed, so the ID is a random UUIDv4 and acts
as a bearer secret. Real production needs buyer accounts.

## Visualizer (phase 6)

**Why not SSE from PHP-FPM.** FPM serves one request per process. An open SSE connection
holds that process and its memory until the tab closes, so 20 viewers can use up a pool of 20
and block purchases. Node holds idle sockets cheaply on one event loop; FPM cannot. The Mercure
hub holds the connections, and PHP only sends it a short POST.

**Why events come from activities.** Temporal re-runs workflow code from history to rebuild
state, so a side effect there would repeat on every replay and break determinism. Activities
run outside replay. One activity interceptor (like a Nest interceptor) emits step events for
every activity, so the steps do not contain visualizer code.

**Event flow**
1. Store in Postgres on a separate connection, so an error cannot abort the purchase's
   transaction. Then publish to Mercure with a short timeout. Errors are logged and swallowed.
2. Event IDs derive from order, step, attempt and type, so a repeated emit is a no-op.
   `sequence` has no gaps within an order.
3. The UI subscribes first and buffers, then loads history, then merges. Loading first would
   lose events that arrive between the two calls.
4. The reducer drops known IDs and holds events that arrive early. On a gap, a reconnect, or a
   quiet unfinished order, it reloads the history.

**Additions to your event shape.** Three things you asked to see cannot be derived from it:
- `maxAttempts` and `nextAttemptAt`, for "attempt 2 of 5" and the countdown
- A `worker state changed` type, for "waiting for a worker". A dead worker cannot report
  itself, so `worker-watch` polls RoadRunner's health endpoint and emits on change
- `orderId` is null for breaker and worker events, which belong to no single order

**Strategies panel** (added after the first version). Nine cards name the patterns at work and
light up on proof from the backend. See `docs/phase-6.md` for what counts as proof.

**Offline version** for GitHub Pages: the same page, replaying recorded purchases. See
`docs/phase-6.md`.

**Demo controls.** `/dev/*` routes are only registered when `DEMO_CONTROLS_ENABLED=1`. The
scenario is global to the provider, so two people demoing at once affect each other.

With "Provider down", the refund keeps retrying until you choose another scenario. That is the
correct behaviour, and the scene will say so.

## Phases

**1. Skeleton.** Compose, PHP image, Symfony, `GET /health` (Postgres and Redis), Makefile,
PHPUnit, PHPStan, PHP-CS-Fixer, GitHub Actions.
*Done when* one command starts the stack and CI passes.

**2. Domain and database.** `Game`, `LicenseKey`, `Order`, status enums, migrations, seed,
key reservation, `GET /games`.
*Done when* the concurrency test passes: parallel processes compete for fewer keys than
buyers, with no duplicates and no oversell. `GET /games` queries the tables directly until phase 3.

**3. Commands, queries, read model.** The buses, projector, `POST /orders`, `GET /orders/{id}`.
*Done when* a repeated `Idempotency-Key` creates one order, sequentially and in parallel. The
workflow starter is an interface here, with a temporary version that only creates the order.

**4. Provider and breaker.** Provider container with configurable rates, payment client,
Redis breaker.
*Done when* unit tests cover every breaker transition, and an integration test shows two
processes sharing state and only one probe in half-open.

**5. Temporal.** Workflow, activities, compensations, worker.
*Done when* workflow tests pass for the happy path, declined card, provider timeout and
compensation order, and a replay test guards determinism.

**6. Visualizer.** Starts with **2 static design mock-ups, then stops for your choice**. Then
the event store and publishing, scene, controls, timeline and "Show code" links.
*Done when* the reducer unit tests and two Playwright scenarios (success, declined) pass, and
a test shows that a purchase completes with Mercure down.

**7. Failure tests, README, clean-up.** Kill the worker mid-purchase, provider outage and
recovery, charged-but-timed-out, late steps after compensation. README with diagram, failure
guide, trade-offs, production gaps, the AI-assistance statement, and the GIF of a payment
being undone. Added for the job this project is for: our own PHPStan rules, Prometheus metrics
with alerts, and GraphQL for reading. See `docs/phase-7.md`.

## Risks

| Risk | Plan |
|---|---|
| Temporal's time-skipping test server does not run on Alpine (confirmed) | Run it in a small Debian container, used only by tests. Works |
| Worker state leaks between activities (long-lived process) | Reset Doctrine's entity manager after each activity |
| RoadRunner's health endpoint may not reflect the Temporal connection | Confirmed: it stays healthy when Temporal is gone. So it only shows whether the worker process runs, which is what the scene needs |
| The full stack needs memory on an 8 GB Docker VM | Set memory limits per container |

## Defaults (approved)

1. **nginx + PHP-FPM**, not FrankenPHP. FrankenPHP has Mercure built in and would save two
   containers, but FPM is what most Symfony teams run and what interviewers ask about.
2. **`buyerEmail` in the request body** identifies the buyer, since there is no auth.
3. **The event additions** listed above.
