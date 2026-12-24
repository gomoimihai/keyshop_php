import { expect, test, type Page } from '@playwright/test'

const strategy = (page: Page, name: string) => page.getByRole('region', { name: 'Strategies' }).getByRole('button', { name })

test.beforeEach(async ({ page }) => {
  await page.goto('/')
  await expect(page.getByText('● Connected')).toBeVisible()
})

test('a purchase completes, step by step', async ({ page }) => {
  await page.getByRole('button', { name: 'Success' }).click()

  await expect(page.getByTestId('scene')).toHaveAttribute('data-outcome', 'completed')
  await expect(page.getByTestId('now')).toContainText('paid exactly once')
  for (const step of ['Create order', 'Reserve key', 'Charge card', 'Deliver key']) {
    await expect(page.getByRole('listitem').filter({ hasText: step })).toContainText('✓ Done')
  }
  for (const name of ['One key, one buyer', 'Transactional outbox', 'Read model']) {
    await expect(strategy(page, name)).toContainText('Used')
  }
  await expect(strategy(page, 'Saga')).not.toContainText('Used')
})

test('a declined card is undone in reverse order', async ({ page }) => {
  await page.getByRole('button', { name: 'Card declined' }).click()

  await expect(page.getByTestId('token')).toHaveAttribute('data-kind', 'undo')
  await expect(page.getByTestId('scene')).toHaveAttribute('data-outcome', 'cancelled')
  await expect(page.getByRole('listitem').filter({ hasText: 'Charge card' })).toContainText('✕ Card declined')
  const undone = page.getByRole('listitem').filter({ hasText: '↩ Undone' })
  await expect(undone).toHaveText([/Refund/, /Release key/, /Cancel order/])
  await expect(strategy(page, 'Saga')).toContainText('Used 3×')
})

test('a strategy explains itself and can be tried', async ({ page }) => {
  await strategy(page, 'Idempotent payment').click()
  await page.getByRole('button', { name: 'Try it: Charged, but timed out' }).click()

  await expect(strategy(page, 'Idempotent payment')).toContainText('Used')
  await expect(strategy(page, 'Retry with backoff')).toContainText('Used')
  await expect(page.getByTestId('scene')).toHaveAttribute('data-outcome', 'completed')
})

test('a request that is sent twice buys once', async ({ page }) => {
  await page.getByRole('button', { name: 'Send same request twice' }).click()

  await expect(page.getByRole('status')).toContainText('Only one purchase runs')
  await expect(strategy(page, 'Idempotent request')).toContainText('Used')
  await expect(page.getByTestId('purchases').getByRole('button')).toHaveCount(1)
})

test('only one of ten buyers gets the last key', async ({ page }) => {
  await page.getByRole('button', { name: '10 buyers, 1 key' }).click()

  const race = page.getByTestId('race')
  await expect(race.getByText('Sold out')).toHaveCount(9)
  await expect(race.getByText('Got the key')).toHaveCount(1)
})

test('the race is replaced by the next one, and goes away with the next purchase', async ({ page }) => {
  const race = page.getByTestId('race')
  const compete = page.getByRole('button', { name: '10 buyers, 1 key' })

  await compete.click()
  await expect(race).toHaveCount(1)
  const isAnswered = page.waitForResponse((response) => response.url().includes('/dev/last-key'))
  await compete.click()
  await isAnswered
  await expect(compete).toBeEnabled()
  await expect(race).toHaveCount(1)
  await expect(race.getByRole('button')).toHaveCount(10)

  await page.getByRole('button', { name: 'Success' }).click()
  await expect(race).toHaveCount(0)

  // Choosing a purchase from outside the race hides it too.
  await compete.click()
  await expect(race).toHaveCount(1)
  await page.getByTestId('purchases').getByRole('button').nth(-11).click()
  await expect(race).toHaveCount(0)
})
