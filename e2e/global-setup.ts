import { execFileSync } from 'node:child_process';
import { resolve } from 'node:path';

/**
 * Before the run: a fresh e2e database with the fixed data set of
 * tests/E2e/E2eFixtures.php, and up-to-date CSS / JS vendors.
 */
export default function globalSetup(): void {
  const root = resolve(__dirname, '..');
  const console = (...args: string[]) =>
    execFileSync('php', ['bin/console', '--env=e2e', ...args], { cwd: root, stdio: 'pipe' });

  console('doctrine:database:drop', '--force', '--if-exists', '--quiet');
  console('doctrine:database:create', '--quiet');
  console('doctrine:migrations:migrate', '--no-interaction', '--quiet');
  console('doctrine:fixtures:load', '--group=e2e', '--no-interaction', '--quiet');
  console('importmap:install', '--quiet');
  console('sass:build', '--quiet');
}
