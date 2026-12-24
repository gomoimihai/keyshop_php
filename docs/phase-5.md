# Phase 5: the purchase workflow and its compensations

## What was built

- `PurchaseWorkflow`: the saga. The whole purchase reads top to bottom in one method.
- `PurchaseActivities`: the steps and their compensations. Each one is a thin call to a command
  or to the payment gateway.
- Three new commands: `CompleteOrder`, `ReleaseKey`, `CancelOrder`.
- `TemporalPurchaseStarter`: `POST /orders` now starts a workflow.
- Two containers: `temporal` (web UI on http://localhost:8233) and `worker`.

## Concepts, compared to Node

| Temporal / PHP | Node |
|---|---|
| Workflow | An `async` function that survives a crash of its process |
| `yield $activity->charge()` | `await charge()`. PHP has no `await`, so the SDK uses generators |
| Activity | A normal function that may do I/O. Temporal calls it, and retries it |
| Worker | A BullMQ worker, but it runs the workflow code as well |
| RoadRunner | PHP cannot easily hold open connections, so a Go program does, and feeds PHP processes |
| Task queue | A queue name in BullMQ |

## The saga

```
create order  ->  reserve key  ->  charge  ->  complete (reveals the key, no way back)
     |                |              |
cancel order  <-  release key  <-  refund      on failure, in reverse
```

**Compensations are registered before their step.** A step can succeed and still time out. If
the refund were registered after the charge, such a charge would never be refunded.

**So each compensation must work even if its step never ran, or runs later.** A step that timed
out may still arrive after it was undone:

| Late step | What stops it |
|---|---|
| Create order | Cancelling writes a cancelled order, and creating never overwrites one |
| Reserve key | Releasing moves the order out of `pending`, the only status that can reserve |
| Charge | The provider refuses a charge that was already refunded |

**Normal steps give up after 5 attempts. Compensations and the last step never do.** Giving up
on a refund would keep the buyer's money. If an error never goes away, the workflow stays open
and visible in Temporal, and continues once the cause is fixed.

**Why workflow code must be deterministic.** After a crash, Temporal runs the method again from
the start and answers each `yield` from the recorded history. A random number, the clock or a
database call could send it down another path than the one recorded.

## Retries and the circuit breaker together

Temporal's retries serve **one order**. The breaker protects **the provider** from all orders.
When the circuit is open, the activity tells Temporal exactly how long to wait, instead of using
up attempts that are certain to fail.

## A bug in the SDK that the tests found

SDK 2.22 converts `CarbonInterval::milliseconds(1000)` to 1 second *plus* 1000 ms. For 7500 ms the
number even overflows and becomes negative. The real server accepted the 1000 ms value without a
warning; the stricter test server did not. `->cascade()` normalises the interval first.

## How it was tested

- **Workflow tests** run the real workflow on Temporal's test server with scripted activities.
  The server skips waiting times: 20 retries of a refund take milliseconds.
- **Replay test**: replays a stored purchase. It fails if a change to the workflow would break
  purchases that are running during a deployment.
- **Database tests** run every step twice, and run late steps after their compensation.
- Breaking the code on purpose (refund registered too late, steps swapped, late steps not
  blocked, declined card retried) made the matching tests fail each time.

Tried by hand on the running stack:

| Failure | Result |
|---|---|
| Card declined | Undone in 0.7 s, key back in stock |
| Charged, but the answer timed out | Completed, charged once |
| Provider stopped, then started | Completed after it came back |
| Worker killed during the charge, then started | Completed, charged once |
| Temporal stopped | `503`. The same request later returns `202` and completes |

After these runs, none of the sold keys was in Temporal's history or in the container logs.

## Trade-offs

- **An order waits while its refund cannot be confirmed.** During a long provider outage it stays
  `reserved`, and its key stays off the market. Releasing the key first would be quicker, but the
  rule "undo in reverse order" is simpler to reason about.
- **Temporal is a big dependency** for four steps. The alternative is a status column, a queue and
  a cron job that finds stuck orders: less to run, but the retries, timeouts and crash recovery
  become our own code.
- **The Temporal server here is the development one**, a single process with a SQLite file.
- **HTTP tests replace Temporal** with a simple starter, so they stay fast. The workflow tests
  cover the real starter.
- **One PHPStan rule is off for one file.** Activities are declared `void`, but inside a workflow
  the call returns a promise, which PHPStan cannot know.
