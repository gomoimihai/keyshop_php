# keyshop

A backend that sells digital game keys, and a page that shows live what happens inside it.

![A declined card: the reserved key goes back on sale and the order is cancelled](docs/images/payment-undone.gif)

*A declined card. Everything the purchase had done is undone, in reverse order. Each movement
comes from a real event of the backend, played slower than it happened: this took 141 ms.*

**[Try it in your browser](https://gomoimihai.github.io/keyshop_php/)**, without installing anything. That version replays
recordings of real purchases.

Selling a key looks simple until something breaks halfway. This project is about those cases:

- Two buyers want the last key.
- The card is charged, but the answer never arrives.
- The server dies between taking the money and handing over the key.
- The payment provider is down for a while.

**This is a learning and portfolio project, built with AI assistance.** My background is
TypeScript and Node.js. I used it to learn Symfony 8 and Temporal on a problem that needs them.
It has never run in production.

## Run it

You only need Docker. The running stack uses about 1 GB of memory.

```sh
docker compose up --build   # or "make up", which returns when everything is ready
```

`make down` stops it and keeps the data.

| What | Where |
|---|---|
| The live page | http://localhost:5173 |
| The API | http://localhost:8080 |
| Temporal's own page, with every step of every purchase | http://localhost:8233 |
| Prometheus, with metrics and alerts | http://localhost:9090 |
| The raw metrics | http://localhost:8080/metrics |

**On the live page**, start with these:

- **Card declined**: a purchase is undone, step by step.
- **10 buyers, 1 key**: only one buyer wins.
- **Track / Map** changes the view, and **0.25x** slows it down.
- **A crash**: run `docker compose kill worker`, then click **Success**. The purchase waits. Run
  `docker compose start worker`, and it continues.

**With curl:**

```sh
# Games, over REST or GraphQL
curl localhost:8080/games
curl localhost:8080/graphql -H 'Content-Type: application/json' \
  -d '{"query": "{ games { id title availableStock } }"}'

# Buy one. Repeating this with the same Idempotency-Key does not buy a second one
curl localhost:8080/orders -H 'Content-Type: application/json' -H 'Idempotency-Key: my-first-order' \
  -d '{"gameId": "<id from above>", "buyerEmail": "me@example.com"}'

# The status, and the key once the order is completed
curl localhost:8080/orders/<orderId>
```

## How it works

```mermaid
flowchart LR
    buyer([Buyer]) -->|POST /orders| api[API<br/>Symfony]
    buyer -->|GET, GraphQL| api
    api -->|start purchase| temporal[Temporal]
    temporal <-->|steps| worker[Worker<br/>RoadRunner]
    worker -->|orders, keys, outbox| pg[(Postgres)]
    worker -->|charge, refund| breaker{{Circuit breaker}}
    breaker --> provider[Fake payment<br/>provider]
    breaker -.->|shared state| redis[(Redis)]
    pg -->|outbox| projector[Projector]
    projector -->|read model| pg
    api -->|reads the read model| pg
    worker -.->|live events| mercure[Mercure] -.-> page[Live page]
    prometheus[Prometheus] -.->|/metrics| api
```

A purchase is a **saga**: four steps, where each step but the last has an undo.

| Step | Undo |
|---|---|
| Create the order | Cancel the order |
| Reserve a key | Release the key |
| Charge the card | Refund |
| Reveal the key | None. From here it only goes forward |

If a step fails for good, the undos run in reverse order. Temporal stores the progress, so
another worker continues when one dies.

## Break it

Use the buttons on the live page, or these commands. `make test-failure` does most of it in a test.

| Failure | How | What happens |
|---|---|---|
| Card declined | `curl -X PUT localhost:8080/dev/scenario/declined`, then buy | Key released, order cancelled |
| Provider down | `.../dev/scenario/error`, later `.../dev/scenario/success` | Retries, then the breaker opens. If the provider is back in time, the purchase completes. If not, it is undone |
| Charged, but no answer | `.../dev/scenario/chargedTimeout` | Tried again, charged once |
| Worker dies | `docker compose kill worker` during a purchase, then `docker compose start worker` | Continues where it was, charged once |
| Same request twice | Send the same `Idempotency-Key` again | Same order, one purchase |
| Ten buyers, one key | The button "10 buyers, 1 key" | One buyer gets it, nine orders are cancelled |
| Temporal down | `docker compose stop temporal` | `503`. Sending the request again later is safe |
| Live page down | `docker compose stop mercure` | Purchases do not notice |

Go back to normal with `curl -X PUT localhost:8080/dev/scenario/success`.

## Decisions and what they cost

| Decision | Why | Cost |
|---|---|---|
| **Temporal** for the purchase | Retries, timeouts and crash recovery are the hard part, and it solves them | A big system to run for four steps. The alternative is a status column, a queue, and a job that finds stuck orders |
| **Postgres row locks** (`FOR UPDATE SKIP LOCKED`) for keys | The database guarantees one buyer per key, and buyers do not wait for each other | If the last key is locked by a purchase that then fails, another buyer hears "sold out" a moment too early |
| **The order ID is the payment's idempotency key** | A retry can never charge twice | The provider has to support it |
| **Undo steps retry forever** | Giving up could mean keeping a buyer's money | During a long outage an order waits, and its key stays off the market |
| **The circuit breaker tells Temporal when to retry** | An open breaker would otherwise use up all attempts within seconds | Two parts know about each other, in one method |
| **Separate read model**, updated through an outbox | Reads are cheap, and no event is lost or sent for a change that was rolled back | Stock can look too high for a moment. Buying always checks the real stock |
| **GraphQL only for reading** | It uses the same query handlers as REST, so the rule for showing a key exists once | Two ways to read have to be maintained |
| **Our own PHPStan rules** | Rules such as "a workflow never reads the clock" are checked on every commit, not remembered by a reviewer | They only see direct calls in the workflow class, not what other classes do |

The longer reasoning, phase by phase, is in [`docs/`](docs) and [`PLAN.md`](PLAN.md).

## Tests

```sh
make up            # the tests run inside the stack
make check         # everything CI runs for PHP
make test-failure  # only the failures: kills the worker, breaks the provider
make ui-check e2e  # the page: unit tests, then a real browser
```

- **Unit**: domain rules, every transition of the breaker, the PHPStan rules.
- **Integration**: real Postgres, Redis and provider. Parallel processes compete for fewer keys
  than buyers.
- **Workflow**: the real workflow on Temporal's test server, which skips waiting times. A replay
  test fails if a change would break purchases that are running during a deployment.
- **Failure**: the real worker is killed after the money moved, and the provider goes down and
  comes back.

## What is missing for production

- **Accounts.** Anybody who knows an order ID can read its key once it is completed. The ID is
  random, but that is not access control. The live events contain order IDs too.
- **Encrypted keys.** They are plain text in Postgres.
- **A real payment flow**: 3-D Secure, webhooks, and a daily comparison with the provider's books.
- **A real Temporal cluster**, or Temporal Cloud. Here it is the single-process development server.
- **Rate limits**, HTTPS, real secrets, and `/metrics` hidden from the public.
- **Someone to wake up.** Prometheus evaluates the alerts but sends them nowhere. Tracing across
  the services is missing as well.
- **Clean-up** of old idempotency keys and process events. Both tables only grow.

**What I would change first with 100 times the orders:** the projector. It is a single process and
copies the state of one game or order per message. I would run several, then move the outbox to a
broker, then give the read model its own database.
