import { expect, test } from '@playwright/test'

import { sessionFile } from './helpers'

test.describe('Tienda del cliente', () => {
  test.use({ storageState: sessionFile('cliente') })

  test('el cliente ve el catálogo con sus fotos', async ({ page }) => {
    await page.goto('/tienda')
    await expect(page.getByRole('heading', { name: 'Minisúper Teresita' })).toBeVisible()
    const cards = page.locator('ul.pgrid > li')
    await expect(cards.first()).toBeVisible()
    expect(await cards.count()).toBeGreaterThan(5)
    // Las fotos se bajan al estar a punto de verse: la primera tarjeta ya tiene la suya.
    await expect(cards.first().locator('img')).toBeVisible()
  })

  test('buscar "arroz" deja solo productos de arroz', async ({ page }) => {
    await page.goto('/tienda')
    await page.getByLabel('Buscar producto').fill('arroz')
    await page.getByRole('button', { name: 'Buscar', exact: true }).click()
    const cards = page.locator('ul.pgrid > li')
    await expect(cards.first()).toContainText(/arroz/i)
    for (const text of await cards.allInnerTexts()) expect(text.toLowerCase()).toContain('arroz')
  })

  test('el cliente no puede entrar a la caja', async ({ page }) => {
    await page.goto('/caja')
    await expect(page).toHaveURL(/\/sin-permiso/)
  })
})
