import { expect, test } from '@playwright/test'

import { sessionFile } from './helpers'

test.describe('Bodega', () => {
  test.use({ storageState: sessionFile('bodega') })

  test('el bodeguero entra directo a la bodega y recorre sus cuatro secciones', async ({ page }) => {
    await page.goto('/')
    await expect(page).toHaveURL(/\/bodega/)

    await expect(page.getByRole('heading', { name: 'Inventario' })).toBeVisible()

    await page.getByRole('tab', { name: /Reposición/ }).click()
    await expect(page.getByRole('heading', { name: 'Reposición sugerida' })).toBeVisible()

    await page.getByRole('tab', { name: 'Entrada de mercadería' }).click()
    await expect(page.getByRole('heading', { name: 'Entrada de mercadería' })).toBeVisible()

    await page.getByRole('tab', { name: /Vencidos/ }).click()
    await expect(page.getByRole('heading', { name: 'Vencidos en el estante' })).toBeVisible()
  })

  test('el inventario lista los productos y filtra por nombre', async ({ page }) => {
    await page.goto('/bodega')
    const rows = page.locator('table').first().locator('tbody tr')
    await expect(rows.first()).toBeVisible()
    await page.getByRole('searchbox').first().fill('leche')
    await page.getByRole('button', { name: 'Buscar', exact: true }).click()
    await expect(rows.first()).toContainText(/leche/i)
  })

  test('el bodeguero no puede ver los pedidos a proveedores (son de la administración)', async ({ page }) => {
    await page.goto('/pedidos')
    await expect(page).toHaveURL(/\/sin-permiso/)
  })
})
