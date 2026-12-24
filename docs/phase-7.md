# Phase 7: failure tests, metrics, GraphQL, README

## What was built

- **Failure tests** (`make test-failure`): real worker, real Temporal, real provider, broken on purpose.
- **Two PHPStan rules** in `/phpstan`, for project rules that only reviewers checked until now.
- **Metrics** at `/metrics`, a Prometheus container, and six alerts with tests (`make alerts`).
- **GraphQL** at `POST /graphql`, for reading games and orders.
- **README** with the GIF, the diagram, the failure guide and the gaps.
- **CI** keeps the Composer packages between runs. GitHub had refused downloads (429).

## Decisions

**Failure tests use the normal Temporal server.** The test server skips waiting times, but the
breaker and the provider use the real clock. With skipped time, a purchase would use up its five
attempts before the breaker lets one through. The tests have their own Temporal namespace, so the
development worker never picks up their purchases. The price: 40 seconds.

**The worker is killed with SIGKILL**, after the provider wrote down the charge and before it
answered. This is the worst moment: the money has moved and nobody on our side knows it. The test
then checks that the order is still `reserved`, starts a new worker, and expects one charge.

**A PHPStan rule is like a custom ESLint rule**, but it also knows types. PHPStan walks through the
syntax tree and calls the rule for each node of the type it asked for. `DeterministicWorkflowRule`
looks at calls, `ActivityLimitsRule` at `Workflow::newActivityStub()`. Both only see what is
written in that place. A workflow that calls a helper that calls `time()` is not found. The replay
test is the second line of defence.

**Metrics are counted where the process events are reported**, because everything already passes
there. An event that is reported twice is counted once. Counters live in Redis: every PHP-FPM
request and every worker process has its own memory, unlike a Node process with `prom-client`.
Breaker state and waiting messages are not counted but read when Prometheus asks.

**No order ID in a label.** Each new label value is a new time series that Prometheus keeps.

**Alerts are about buyers and money, not about CPU.** The most useful one is "orders come in, but
none ends": it notices a dead worker, a broken Temporal and a bug alike.

**GraphQL sits on the query bus.** The controller calls the same handlers as REST. So the rule that
only a completed order shows its key is not written a second time.

**One query for the games of many orders.** `GameLoader` first collects the ids and then loads
them together, like DataLoader in Node. Without it, 50 orders would mean 50 queries for games (the
"N+1 problem"). The orders themselves are still read one by one.

**A limit on the size of a query.** One GraphQL request can ask for the same field a thousand times
under different names. Above a complexity of 200, about one point per field, it is refused.

## Limits

- Redis has no disk here, so a restart sets the counters to zero. Prometheus expects that and
  `increase()` handles it.
- If Redis hangs instead of refusing, each event can wait up to 2 seconds for it.
- `/metrics` is open. In production only Prometheus may reach it.
- The GraphQL schema is parsed on every request. That is fast at 40 lines, and would need a cache
  at 4,000.

## Your exercise

The third rule is still missing: **`src/Domain` imports nothing from Symfony, Doctrine or Temporal.**
