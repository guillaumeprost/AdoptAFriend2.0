# End-to-end tests

Real Chrome, driven by [Playwright](https://playwright.dev), against the app running for real: JavaScript (Stimulus controllers, CSRF tokens), CSS, uploads and redirects included. The PHPUnit tests in `tests/` cover the rest, faster.

## Run them

Needs PHP, the Postgres container (see the main README) and Node 20+.

```bash
cd e2e
npm ci                                  # once
npx playwright install chromium         # once, and after a Playwright upgrade

npx playwright test                     # everything, headless
npx playwright test --ui                # pick tests, watch them run, time-travel in each step
npx playwright test adoption            # only the files matching "adoption"
npx playwright show-report              # last HTML report, with traces of failures
```

Each run:
1. recreates the `<dbname>_e2e` database (`adopt_e2e` locally) and loads the fixed data set of `tests/E2e/E2eFixtures.php`, then starts the app with PHP's built-in server on http://127.0.0.1:8001, in the `e2e` Symfony environment (`start-server.sh`). Port 8001 must be free;
2. logs in each test account once (`tests/auth.setup.ts`) and reuses the sessions.

Your `adopt` and `adopt_test` databases are never touched. Outgoing HTTP calls (geocoding) are answered by `tests/E2e/FakeNominatim.php`. Uploaded photos land in `public/upload/`, like in dev.

## Data

| Account | Password | Role |
|---|---|---|
| `membre@e2e.test` (Camille Martin) | `e2e-password` | Member of *Refuge des Collines* |
| `adoptant@e2e.test` (Alex Durand) | `e2e-password` | Adopter |
| `adoptant2@e2e.test` (Sam Petit) | `e2e-password` | Second adopter |

Animals of the shelter: Rex (dog, male, vaccinated, Lyon), Bella (dog, female, adoption + foster, Lyon), Mina (cat, female, foster only, Paris), Filou (cat, male, Paris), Oscar (adopted, so hidden).

Tests that create data give it a unique name (`unique()` in `tests/support.ts`) and only check their own data, so the order of the files does not matter.

## What is covered

| File | Journey |
|---|---|
| `visitor.spec.ts` | Browse animals, adoption / foster tabs, an animal's page; anonymous visitors are sent to registration |
| `search.spec.ts` | Search form filters — **marked as failing** (`test.fail`) until [#9](https://github.com/guillaumeprost/AdoptAFriend2.0/issues/9) is fixed; Playwright will report them once they pass, then remove the marks |
| `account.spec.ts` | Sign up, log in, log out; wrong password |
| `adoption.spec.ts` | The association publishes a dog with a photo; two adopters send requests with the questionnaire; the association filters its received requests, writes an internal note, moves one request up to adoption; the adopter sees the steps but not the note; the other request is refused automatically; the dog leaves the search |
| `animals.spec.ts` | Publish, edit and delete an animal |
| `favorites.spec.ts` | Add a favorite from the search (JavaScript), find it in "Mes favoris", remove it |
| `mobile.spec.ts` | On a phone screen: menu, an animal's page, sending a request, nothing wider than the screen |

## Writing a test

- Find elements the way a visitor does: `getByRole`, `getByText`, labels. Avoid CSS classes; when a page has no accessible name for something, prefer fixing the page.
- Log in by reusing a session: `test.use({ storageState: ADOPTER.state })`. Several users in one test: one browser context each (see `adoption.spec.ts`).
- Helpers and accounts are in `tests/support.ts`.

## In CI

The *End-to-end tests (Chrome)* job runs on every pull request to `main`, next to the PHPUnit job. Both are required by the `Protéger main` ruleset: a pull request cannot be merged while one of them fails. When the job fails, download the `playwright-report` artifact and open `playwright-report/index.html` (or `npx playwright show-trace` on a `trace.zip`) to replay the failure step by step.
