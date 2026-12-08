import { expect, test } from '@playwright/test'

import { sessionFile } from './helpers'

test.describe('Cajero', () => {
  test.use({ storageState: sessionFile('caja') })

  test('el cajero entra a la caja y busca un producto', async ({ page }) => {
    await page.goto('/')
    await expect(page).toHaveURL(/\/caja/)
    await expect(page.getByPlaceholder(/Buscar producto/)).toBeVisible()
  })

  test('el cajero no puede abrir el cierre diario (es de la administración)', async ({ page }) => {
    await page.goto('/cierre-diario')
    await expect(page).toHaveURL(/\/sin-permiso/)
  })
})

test.describe('Administración', () => {
  test.use({ storageState: sessionFile('admin') })

  test('la administración ve el cierre diario: la tabla por método de pago o el aviso de que no hubo ventas', async ({ page }) => {
    await page.goto('/cierre-diario')
    await expect(page.getByRole('heading', { name: 'Cierre diario' })).toBeVisible()
    // Según el día hay ventas (tabla con los métodos de pago) o no las hay (mensaje de que no hubo movimiento).
    const table = page.getByRole('rowheader', { name: 'Efectivo' })
    const empty = page.getByText('No hubo ventas ni recargas en esta fecha.')
    await expect(table.or(empty)).toBeVisible()
  })

  test('la administración abre los pedidos a proveedores', async ({ page }) => {
    await page.goto('/pedidos')
    await expect(page.getByRole('heading', { name: /pedidos/i }).first()).toBeVisible()
  })

  test('el menú lateral lleva a Bodega', async ({ page }) => {
    await page.goto('/caja')
    await page.getByRole('link', { name: 'Bodega' }).click()
    await expect(page).toHaveURL(/\/bodega/)
  })
})
