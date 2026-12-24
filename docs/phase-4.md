# Phase 4: fake payment provider and circuit breaker

## What was built

- `payment-provider/`: a separate container that plays an external payment company. It shares
  no code or data with keyshop.
- `PaymentGateway`: the interface the application uses, with an HTTP client behind it.
- A circuit breaker, written by hand, with its state in Redis.

Nothing calls the gateway yet. The Temporal workflow does that in phase 5.

## Concepts, compared to NestJS

| Symfony / PHP | NestJS / Node |
|---|---|
| Scoped HTTP client `payment.client`, injected with `#[Target]` | A configured Axios instance from `HttpModule.register()` |
| `#[AsDecorator]`: wraps a service, and callers do not notice | No built-in equivalent; a custom provider that injects the original one |
| `MockClock` | Jest fake timers, but injected and not global |
| `ClockInterface` instead of `time()` | Injecting a clock instead of calling `Date.now()` |

## Trying each failure

```sh
curl -X PUT localhost:8081/config -d '{"rates":{"error":100}}'
```

| Outcome | Behaviour | What our client reports |
|---|---|---|
| `success` | 201 | Success |
| `declined` | 402 | `CardDeclined`, final |
| `error` | 500, nothing recorded, also for refunds | `PaymentUnavailable`, try again |
| `slow` | Answers after 2 s | Success, because the limit is 3 s |
| `chargedTimeout` | Takes the money, answers after 6 s | `PaymentUnavailable`, try again |

Mix them with rates that add up to 100, for example `{"success":80,"declined":20}`.

## The hard case: charged, but no answer

After a timeout we cannot know whether the money was taken. Guessing "no" and charging again
could take it twice. Guessing "yes" could give a key away for free. The only safe step is to
**repeat the request with the same idempotency key**: the provider then returns the recorded
result, or charges now if it had not. That is why the order ID is the idempotency key.

**The reverse case**: we give up and refund, and then the delayed charge arrives. The provider
marks a refund for an unknown key as `voided`, and refuses the late charge.

## The circuit breaker

```
          3 failures in a row
 CLOSED ----------------------> OPEN
   ^                            |  ^
   | probe succeeds    after 10 s  | probe fails
   |                            v  |
   +------------------------ HALF-OPEN (one call at a time)
```

**The rules are separate from the storage.** `CircuitState` is immutable, and each method
returns the next state, like a Redux reducer. It can be tested without Redis or waiting.

**Many workers, one state.** Read, compute, then save *only if nobody changed it meanwhile*,
otherwise start again. The compare and the write happen in one small Lua script, because Redis
runs a script as a single step. `SharedCircuitTest` releases 8 processes at once when a probe
is due, and exactly one makes the call. Without the comparison, all 8 did.

**Three details that are easy to miss:**
- If the worker running the probe dies, nobody would ever report back. So a probe expires
  after 5 s and another worker may try.
- A slow call can finish after the state has moved on. Its result is ignored.
- A declined card is a *correct* answer, so it counts as a success. Otherwise three customers
  with empty accounts would stop all sales.

## How the breaker and Temporal's retries work together

| | Temporal's retries | Circuit breaker |
|---|---|---|
| Protects | One order | The provider, from all orders |
| Knows | This order's attempts | The recent calls of every worker |

Without coordination they fight: the open breaker refuses at once, Temporal retries, and an
order burns its 5 attempts in seconds without one real call. So an open breaker reports
`retryAfterMs`, and phase 5 passes it to Temporal as the delay before the next attempt.

The HTTP client itself never retries. Three tries there times five in Temporal would be 15
calls to a provider that is already struggling.

## Decisions and trade-offs

**If Redis is down, payments go through unprotected.** Losing the protection is better than
stopping sales. The error is logged.

**"3 failures in a row" is a simple rule.** With 50% errors it may never open. Production
breakers usually measure an error rate over a time window.

**`max_duration`, not only `timeout`.** In Symfony, `timeout` limits silence between bytes. A
provider that sends one byte per second would hold a worker forever.

**Workers use their own clocks.** If two servers disagree by a second, a probe starts a second
early or late, which does no harm here.

**The provider keeps its data inside its container.** Recreating the container forgets all
charges. That is fine for a fake, and it makes a clean start easy.
