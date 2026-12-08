import { expect, type Page } from '@playwright/test'

/** The fictitious accounts that `php artisan db:seed` creates (password "password"). */
export const ACCOUNTS = {
  cliente: { email: 'cliente1@teresita.test', staff: false },
  admin: { email: 'admin@teresita.test', staff: true },
  caja: { email: 'caja@teresita.test', staff: true },
  bodega: { email: 'bodega@teresita.test', staff: true },
} as const

export type Role = keyof typeof ACCOUNTS

export const PASSWORD = 'password'

/** Where the saved session of each role lives (not committed). */
export const sessionFile = (role: Role) => `e2e/.auth/${role}.json`

/** Fills the login form; the tab "Trabajo en un negocio" is for the staff, "Soy cliente" for the clientes. */
export async function fillLogin(page: Page, email: string, password: string, staff: boolean) {
  await page.goto('/login')
  await expect(page.getByRole('heading', { name: 'Iniciar sesión' })).toBeVisible()
  if (staff) await page.getByRole('tab', { name: 'Trabajo en un negocio' }).click()
  await page.getByPlaceholder('nombre@correo.com').fill(email)
  await page.locator('input[type="password"]').fill(password)
  await page.getByRole('button', { name: 'Entrar' }).click()
}
