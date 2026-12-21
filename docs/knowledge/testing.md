# Testing

The suite uses Pest on top of PHPUnit. It is organised by purpose and never
touches the network.

## Suites

Defined in `phpunit.xml.dist`:

| Suite | Directory | Purpose |
| --- | --- | --- |
| Unit | `tests/Unit` | Domain rules in isolation. |
| Feature | `tests/Feature` | Endpoints and admin flows through HTTP. |
| Contract | `tests/Contract` | Legacy request and response shapes. |
| Parity | `tests/Parity` | Extraction against recorded oracle output. |
| Architecture | `tests/Architecture` | Layer rules. |
| Performance | `tests/Performance` | Bounded-work checks. |

## Running

```bash
php artisan test --compact                          # everything
php artisan test --compact tests/Feature/FeedEndpointTest.php
php artisan test --compact --filter=testName
php artisan test --testsuite=Parity
vendor/bin/phpunit tests/Unit/SmokeTest.php          # runner directly
```

Run the narrowest set that covers your change, and rerun a test after each edit
to it.

## Helpers

`tests/Pest.php` provides, among others:

- `htmlFixture($name)`: contents of a file in `tests/Fixtures/html`.
- `isolateNetwork()`: binds `Tests\Support\FixedResolver` (every host resolves to
  a fixed public address) and points pattern paths at an empty temp directory.
- `zipWith($entries)`: zip bytes for importer tests.
- Helpers for a persisted admin session.

`tests/TestCase.php` is the base case. Fixtures live in `tests/Fixtures`
(feeds, html, legacy, parity, patterns) and expected output in `tests/Golden`.

## Rules

- Never make a real request or DNS lookup. Fake HTTP (`Http::fake`) and pin DNS;
  call `isolateNetwork()` in any test that reaches the fetch pipeline.
- Prefer factories over hand-built models.
- A bug fix needs a regression test that fails before the fix.
- Do not tune parity fixtures or thresholds to make a test pass
  ([extraction](extraction.md)).
- Keep tests deterministic: no sleeps, no wall-clock dependencies, no ordering
  assumptions.
