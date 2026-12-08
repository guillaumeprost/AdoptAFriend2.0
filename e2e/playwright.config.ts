import { defineConfig, devices } from '@playwright/test';

const PORT = Number(process.env.E2E_PORT ?? 8001);
export const BASE_URL = `http://127.0.0.1:${PORT}`;

/**
 * End-to-end tests: a real Chrome against the app running in the "e2e"
 * Symfony environment, on its own database (<dbname>_e2e), reset before each run
 * by start-server.sh.
 */
export default defineConfig({
  testDir: './tests',
  // The tests share one database: run them one after the other, in a stable order.
  fullyParallel: false,
  workers: 1,
  forbidOnly: !!process.env.CI,
  retries: process.env.CI ? 1 : 0,
  reporter: process.env.CI ? [['list'], ['html', { open: 'never' }], ['github']] : [['list'], ['html', { open: 'never' }]],
  use: {
    baseURL: BASE_URL,
    locale: 'fr-FR',
    timezoneId: 'Europe/Paris',
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
    video: 'retain-on-failure',
  },
  projects: [
    { name: 'setup', testMatch: /auth\.setup\.ts/ },
    {
      name: 'chrome',
      use: { ...devices['Desktop Chrome'] },
      dependencies: ['setup'],
      testIgnore: /mobile\.spec\.ts/,
    },
    {
      name: 'mobile',
      use: { ...devices['Pixel 7'] },
      dependencies: ['setup', 'chrome'],
      testMatch: /mobile\.spec\.ts/,
    },
  ],
  webServer: {
    // Resets the e2e database, then runs PHP's built-in server (see start-server.sh).
    command: 'e2e/start-server.sh',
    cwd: '..',
    url: `${BASE_URL}/`,
    env: { APP_ENV: 'e2e', APP_DEBUG: '1', E2E_PORT: String(PORT) },
    // Always start our own server: that is also what resets the database.
    reuseExistingServer: false,
    timeout: 120_000,
    stdout: 'ignore',
    stderr: 'pipe',
  },
});
