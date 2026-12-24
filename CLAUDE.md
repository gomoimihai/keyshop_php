# keyshop

A backend that sells digital game keys, plus a live visualizer of the purchase saga.
Portfolio project: the owner is interviewed on this code, so clarity beats cleverness.
See `PLAN.md` for the design and the current phase.

## Who this is for

The owner is a senior TypeScript/Node.js engineer (NestJS, Postgres, AWS), with old PHP
and no prior Symfony or Temporal. When introducing a PHP, Symfony or Temporal concept,
compare it briefly to the NestJS/Node equivalent.

## How we work

One phase at a time. Never start the next phase until the owner says "next".

At the end of every phase:
1. Run the tests, PHPStan and the formatter (plus the UI checks from phase 6). Show the real output.
2. Write `docs/phase-N.md`: what was built, why, and the trade-offs.
3. Ask 3 interview questions about the phase, then correct the answers.
4. Give the owner one small change to write by hand, then review it.
5. Suggest a commit message, then stop. Do not commit unless asked.

Check the current official docs before writing code that uses Symfony or the Temporal PHP
SDK. Do not rely on memory for their APIs. Since Symfony 8.2, each component is configured
at its own root key (`messenger:`, `cache:`), not under `framework:`. `config/reference.php`
lists every option of the installed bundles.

## Commands

PHP is not installed on the host: everything runs in Docker. These targets are created in
the phase shown. They run inside the `api` container, so start the stack first with `make up`.

| Command | What it does | Phase |
|---|---|---|
| `docker compose up --build` | Start everything, including migrations and seed data | 1 |
| `make up` / `make down` | Same, in the background / stop, keeping the data | 1 |
| `make test` | All PHPUnit suites | 1 |
| `make test-unit` / `make test-integration` / `make test-workflow` | One suite | 1 / 2 / 5 |
| `make test-failure` | Kills the worker and breaks the provider during real purchases, about 1 minute | 7 |
| `make alerts` | Tests the Prometheus alert rules | 7 |
| `make stan` | PHPStan, max level | 1 |
| `make cs` / `make cs-check` | Fix / check formatting | 1 |
| `make migration` / `make schema` | Generate a migration / check that mapping and database agree | 2 |
| `make check` | Everything CI runs for PHP | 1 |
| `make sh` | Shell in the PHP container | 1 |
| `make ui-check` / `make e2e` | UI lint, types and unit tests / Playwright, against the running stack | 6 |

Limit memory and parallelism in Docker builds: do not compile `ext-grpc` from source
(see `PLAN.md`, "Versions").

After changing PHP code that a long-running process uses, restart it:
`docker compose restart worker projector worker-watch`. Unlike FPM, they keep the old code in memory. Temporal's web UI is on `localhost:8233`.

The visualizer is on `localhost:5173` (`UI_PORT`). After a UI change: `docker compose up -d --build ui`,
or run `npm run dev` in `ui/` for a dev server on `localhost:5174` that uses the running stack.
`DEMO_CONTROLS_ENABLED` is 1 in `.env.dev`. Turn it off in `.env.local`, not in `compose.yaml`.

Pass `CarbonInterval::milliseconds(...)` to Temporal only with `->cascade()`: SDK 2.22 otherwise
counts everything above a second twice.

Prometheus is on `localhost:9090` (`PROMETHEUS_PORT`). The failure tests use Temporal's `test` namespace.

The fake payment provider listens on `localhost:8081`. Change its behaviour with
`curl -X PUT localhost:8081/config -d '{"rates":{"declined":100}}'`. Outcomes: `success`,
`declined`, `error`, `slow`, `chargedTimeout`. The rates must add up to 100.

## Code rules

- `declare(strict_types=1)` in every PHP file. PHPStan at max level, with no baseline.
- Readonly DTOs, enums for statuses, thin controllers (parse, dispatch, respond).
- Our own PHPStan rules are in `/phpstan`, their tests in `tests/PHPStan`.
- `src/Domain` imports nothing from Symfony, Doctrine or Temporal.
- Simplest solution that meets the requirement. No extra features, no auth, no event
  sourcing. The only UI is the visualizer in `/ui`.
- Comments explain why, not what.

## Invariants: never break these

**Keys**
- Two buyers never get the same key. Postgres enforces it, not application code alone.
- Never log, return or publish a key before its order is completed.
- A key never appears in an event, a Messenger message, an exception message, or a Temporal
  input, result or failure. Temporal stores all of those in its history.

**Workflow**
- Workflow code is deterministic: no I/O, randomness, system clock, or event publishing.
- The order ID is the workflow ID and the payment idempotency key.
- Register each compensation before its step. Compensations run in reverse order.
- Every activity and compensation is idempotent, and safe if its step never ran, or runs late.
- Compensations and the final step retry on every error, without limit. Normal steps do not.
- Every activity has explicit timeouts and an explicit retry policy.
- A declined card is not retryable, and does not count as a circuit breaker failure.

**CQRS**
- Commands write to Postgres. Queries read the read model. Events update the read model.
- The read model may be stale. Buying always re-checks real stock.
- Domain events are dispatched inside the transaction that made the change.

**Metrics and GraphQL**
- Never use an order ID, an email or a key as a metric label.
- A failure to count something never breaks a purchase.
- GraphQL only reads, and only through the query bus.

**Process events (visualizer)**
- Emitted from activities and other backend code, never from workflow code.
- A failure to store or publish one never breaks a purchase.
- The UI never simulates progress. Every animation comes from a real event. The offline version
  replays recordings of real events (`npm run record` in `ui/`), and says that it does.
- Scenario controls exist only when `DEMO_CONTROLS_ENABLED=1`.
