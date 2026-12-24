# Phase 6: the live visualizer

Open http://localhost:5173 and start a purchase.

## What was built

- **Process events**: each step, retry, compensation, breaker change, worker change and read
  model update becomes one row in Postgres and one live message.
- **Mercure**: a small server that holds the browsers' connections. PHP sends it a short POST.
- **The page** (`/ui`, React and TypeScript): the same live purchase in two views, "Track" and
  "Map", with a timeline, an explanation, the PHP code behind the current step, and controls.
- **Strategies panel**: nine cards, one per pattern that keeps a purchase safe. A card lights up
  when the purchase uses it, and explains the problem, the answer and the code.
- **The race**: "10 buyers, 1 key" shows all ten purchases side by side.
- **Demo controls** (`/dev/*`): choose how the provider behaves, add a game with one key.
- **`worker-watch`**: a stopped worker cannot report itself, so another process asks every second.

## The way of an event

```
activity / breaker / projector / worker-watch
      |
      +--> Postgres (history, own connection)
      +--> Mercure --> browser: sort, drop duplicates --> queue --> scene
```

## Decisions

**Why not send live events (SSE) from PHP-FPM.** FPM uses one process per open request. Twenty
open tabs would block twenty processes, and purchases would have to wait. Node can hold
thousands of idle connections on one event loop. Mercure (written in Go) does that job here.

**Why events come from activities, never from the workflow.** Temporal runs workflow code again
to rebuild its state. An event sent there would be sent again each time. One interceptor wraps
all activities, like a Nest interceptor, so the steps contain no visualizer code.

**A strategy card needs proof, not a guess.** A retry does not prove that the provider recognised
the charge, so the provider has to say it. What counts as proof:

| Card | Lights up when | Reported by |
|---|---|---|
| Idempotent request | The claimed key already belongs to an order | Wrapper of the request store |
| Durable workflow | A step starts after the worker was gone | The page, from worker and step events |
| One key, one buyer | An order holds the lock on a key, or finds none left | Wrapper of the key repository |
| Idempotent payment | The provider answers `Idempotent-Replayed: true`, as Stripe does | Wrapper of the payment client |
| Retry, saga, breaker | A retry, an undo step, a change of the breaker | As before |
| Transactional outbox | The projector receives the message, which only a committed transaction can send | Projector |
| Read model | The read model is updated | Projector |

The wrappers are Symfony decorators: a class with the same interface around the real one, like a
Nest provider that wraps another. So the purchase code does not know about the visualizer. The
key and request wrappers report inside an open transaction, so a slow report holds a lock a
little longer, about 1.5 seconds at worst.

**A failed event never breaks a purchase.** Events use their own database connection, because an
error in Postgres aborts the whole transaction it happens in. Time limits are short, and errors
are logged and dropped. The tests point at an address where no hub listens, so every one of them
checks this. The price: an event can be lost, and the picture is then incomplete.

**The key cannot leak through an event.** An event has no free text field, only codes such as
`card_declined`. So no error message can carry a key into it.

**Listen first, load the history second.** The other way round, events between the two calls
would be missed. Events that arrive twice are dropped by ID, and events that arrive early wait
until the gap before them is filled. The browser loads the history again after a reconnect, on
a gap, and every 5 seconds while the watched purchase is unfinished.

**The playback is slower than reality, and never ahead of it.** A purchase takes a fraction of a
second. Events queue up and are shown one by one. Without a new event nothing moves. The
timeline shows the real times. The countdown to a retry uses the real time of the next attempt.

**Each effect has a cause.** The lock closes when the key is reserved, the message flies when the
order list was updated, the ring of ticks empties exactly when the next attempt is due, and a
station spins for as long as its call is running. The light on the stage follows the token.

**Moving things do not render React.** The position of the token is a Motion value, which writes
to the page directly. Only transforms and opacity are animated. With "reduce motion" switched on,
the token jumps and nothing flies.

**The timeline is a waterfall.** Each bar starts where it really started, by the clock of the
backend. So the growing waits between attempts are visible.

## The offline version (GitHub Pages)

`npm run build:offline` in `ui/` builds the same page without a backend. It **replays recordings
of real purchases** and says so at the top. Nothing in it is invented, not even the timing.

- `npm run record` buys on the running stack and writes `src/backend/recordings.json`. For
  "Worker crash" it really kills the worker during the charge. Run it again after changing events.
- The page talks to one interface, `Backend`, with a live and a recorded version. The build picks
  one, so neither version contains the other.
- Order IDs are replaced by numbers in the file, and each replay makes new ones.
- `.github/workflows/pages.yaml` publishes it on every push to `main`. "Show code" makes the
  shown PHP files part of the public page.
- A unit test plays every recording and checks its outcome. So a change that no longer fits the
  recordings fails before it is published.

## Limits, and what production would need

- **Anyone can listen to the live events.** They contain order IDs, and an order ID is all you
  need to read a key. This is fine on a laptop. Production needs a private topic per buyer.
- **The scenario is global.** Two people who demo at the same time affect each other.
- **"Provider down" never finishes** once the charge gave up: the refund retries until you choose
  another scenario. This is correct, as giving up could keep the buyer's money.
- **"Worker running" only means that its process runs.** RoadRunner's health check stays green
  when Temporal is gone.
- The page has no buttons to stop containers, because that would give a web page control over
  Docker. It shows the command instead.

## Findings

- Temporal's test server does not tell activities their retry limit. The real one does. So
  "attempt 2 of 5" is tested with a separate, faked policy.
- Symfony's HTTP client remembers DNS answers for a minute, so the watcher showed a restarted
  worker as stopped. It now uses `file_get_contents`.
- The first version of the page expected `GET /games` to return a plain list, but it returns
  `{ games: [...] }`. TypeScript cannot check what a server really sends. The browser tests can.

## Tests

- Unit: every possible order of arrival gives the same result, duplicates change nothing.
- PHP: events have no gaps, contain no key, and a purchase completes with no hub.
- Unit: each strategy card lights up on its own proof and on nothing else.
- Browser (`make e2e`): success, declined, charged but timed out, the same request twice, and ten
  buyers for one key, against the running stack.
