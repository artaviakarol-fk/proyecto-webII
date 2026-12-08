import { expect, test } from '@playwright/test'

import { ACCOUNTS, fillLogin, PASSWORD } from './helpers'

test.describe('Inicio de sesión', () => {
  test('una contraseña incorrecta muestra el error y no entra', async ({ page }) => {
    await fillLogin(page, ACCOUNTS.cliente.email, 'contraseña-equivocada', false)
    await expect(page.getByRole('alert')).not.toBeEmpty()
    await expect(page).toHaveURL(/\/login/)
  })

  test('una cuenta de personal en la pestaña de clientes se rechaza con una guía', async ({ page }) => {
    await fillLogin(page, ACCOUNTS.caja.email, PASSWORD, false)
    await expect(page.getByRole('alert')).toContainText('Trabajo en un negocio')
    await expect(page).toHaveURL(/\/login/)
  })

  test('sin sesión, una página privada manda al login y recuerda a dónde iba', async ({ page }) => {
    await page.goto('/bodega')
    await expect(page).toHaveURL(/\/login\?redirect=(%2F|\/)bodega/)
  })
})
