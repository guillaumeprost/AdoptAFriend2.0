#!/usr/bin/env bash
# Started by Playwright (playwright.config.ts → webServer) from the project root:
# a fresh e2e database with the fixed data set of tests/E2e/E2eFixtures.php,
# up-to-date CSS / JS vendors, then the app on PHP's built-in server.
set -euo pipefail

console() { php bin/console --env=e2e "$@"; }

rm -rf var/e2e-mail
console doctrine:database:drop --force --if-exists --quiet
console doctrine:database:create --quiet
console doctrine:migrations:migrate --no-interaction --quiet
console doctrine:fixtures:load --group=e2e --no-interaction --quiet
console importmap:install --quiet
console sass:build --quiet
console cache:warmup --quiet

exec php -S "127.0.0.1:${E2E_PORT:-8001}" -t public e2e/router.php
