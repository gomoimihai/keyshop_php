# Phase 1: skeleton

## What was built

- `docker compose up --build` starts nginx, PHP-FPM, Postgres and Redis. A one-shot `setup`
  container installs the dependencies first.
- `GET /health` returns 200 when Postgres and Redis answer, and 503 when one does not.
  Each check also reports its status and duration.
- `make check` runs the formatter, PHPStan (max level) and PHPUnit in parallel. CI runs the
  same command, so local and CI results cannot differ by configuration.

## Concepts, compared to NestJS

| Symfony / PHP | NestJS / Node |
|---|---|
| PHP-FPM: a pool of processes, each serving one request at a time from fresh state | One process, one event loop, shared state |
| `public/index.php` returns a function that builds the kernel | `main.ts` with `NestFactory.create()` |
| Autowiring reads constructor types; every class in `src/` is a service | `@Injectable()` plus `providers: []` |
| The container is compiled to PHP code ahead of time | The container is resolved at start-up |
| `#[AutoconfigureTag]` and `#[AutowireIterator]` | A multi-provider injected as an array |
| `#[Route]` on an invokable controller | `@Get()` on a controller method |
| `composer.json` / `composer.lock` | `package.json` / `package-lock.json` |
| PHPStan at max level | `tsc --strict`. PHP has no compile step that checks types |

## Decisions and trade-offs

**Alpine's PHP instead of the official image.** The Temporal client needs `ext-grpc`, which
Alpine ships prebuilt. Compiling it ran out of memory. Cost: PHP patch releases arrive later.

**The code is bind-mounted, not copied into the image.** Edits show up without a rebuild, and
`vendor/` is visible to the editor. Cost: this is a development image. Production would copy
the code in, install without dev packages, and enable OPcache preloading.

**Health checks are discovered by tag.** A new check is one new class. A plain constructor
with two arguments would also work today; the tag is worth it because each check stays
testable alone and the controller never changes.

**`/health` is a readiness check, not a liveness check.** It fails when a dependency is down.
An orchestrator should use it to stop sending traffic, not to restart the container:
restarting PHP does not fix Postgres.

**The response says "down", never why.** The reason can contain host and user names, so it
goes to the log only.

**Connections have a 2 second timeout.** With Postgres frozen, `/health` answers 503 in 2 s.
Without it, each request would hold an FPM process for much longer, and there are only 10.

**Doctrine's query log is off.** It includes parameter values, which will later be game keys.
PHP also leaves argument values out of stack traces (`zend.exception_ignore_args`).

**Postgres and Redis are not published to the host.** This avoids port clashes with other
projects. Use `docker compose exec postgres psql -U keyshop`.

## Not verified

The CI workflow has not run on GitHub yet: that happens on the first push.
