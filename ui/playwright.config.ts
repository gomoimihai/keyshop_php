import { defineConfig, devices } from '@playwright/test'

export default defineConfig({
  testDir: 'e2e',
  // The scenario of the payment provider is shared, so purchases must not run side by side.
  workers: 1,
  timeout: 30_000,
  expect: { timeout: 20_000 },
  use: { ...devices['Desktop Chrome'], baseURL: process.env.UI_URL ?? 'http://ui' },
})
