# Functional tests with Bolt in the test kernel

What a project's own request tests (`WebTestCase` / `KernelBrowser`: controllers, forms, admin screens, Bolt pages
with seeded records) need, learned on a project with ~900 such tests. Bolt keeps state the application resets by
starting a fresh PHP process per request; a test kernel serves many requests in one process.

## Database
- SQLite in memory per kernel (`DATABASE_URL='sqlite:///:memory:'` in `.env.test`, also for a second entity manager);
  create the schema in `setUp()` with `SchemaTool::createSchema()` on every entity manager. `$client->disableReboot()`
  keeps one kernel — and so one in-memory database — for all requests of a test.
- Set Bolt's field statics before creating or reading records: `$container->get(\Bolt\Event\Subscriber\EntityServiceProvider::class)->run()`
  gives `Field` its entity manager, sanitiser and Twig, as Bolt does at the start of each request and console command.
- A record needs an author (Bolt's admin list inner-joins it) and its `ContentType` definition
  (`$content->setDefinition($config->getContentType($slug))` — the **slug**, not the key). Select values are stored in the
  type of their option keys (numbers as integers), as the admin stores them.

## Per-request state in shared services
Reset at the start of each main request (a kernel.request listener with a high priority, added in `setUp()`):
- `Bolt\Canonical` caches the request and path of the first request — reset both, or every later page gets the first
  page's canonical URL;
- `Bolt\Widgets` keeps its queue and the list of widgets "rendered for this request";
- Bolt's controllers add the Twig globals `record` / `records` while rendering, and Twig refuses a new global once
  another page initialised the environment: add both as `null` in `setUp()`.

## Requests
- Give the client the production host and HTTPS (`HTTP_HOST`, `HTTPS=on`) so trusted hosts, canonical URLs and secure
  cookies behave as on the site.
- Bolt's file and image fields read the host from PHP's globals, not the request: set `$_SERVER['HTTP_HOST']` in tests
  that render an edit screen or a thumbnail URL, and unset it in `tearDown()`.
- Empty the cache pools the app uses (`cache.app`, rate limiters, the project's own) in `setUp()` — they live in
  `var/cache/test` and are shared by all tests.
- Time-dependent code: Symfony's `ClockSensitiveTrait` (`static::mockTime('2027-06-19 10:30')`) and `ClockInterface`
  everywhere instead of `new \DateTime()`.
- Forms with ALTCHA: sign a cheap challenge with the site's key in the test (a fixed `ALTCHA_HMAC_KEY` in `.env.test`)
  instead of disabling the widget.
- CSRF: read the token from the rendered form (`$crawler->filter('input[name="_token"]')`), never switch CSRF off.

## Assertions worth having in every project with custom code
- **Route exposure**: every route of the router (`router->getRouteCollection()`) requested anonymously and per role:
  admin routes redirect to the login, nothing answers 5xx — this is how Bolt's own 500s on odd input are found.
- **Hostile input**: list parameters (`?page[]=1`), invalid UTF-8, 5,000-character values, out-of-range numbers on
  every form and listing — 4xx, never 5xx, nothing stored.
- **Query budgets**: a DBAL middleware that counts queries (test environment only) and a budget per page, so an N+1
  in a template fails a test instead of the site under load.
