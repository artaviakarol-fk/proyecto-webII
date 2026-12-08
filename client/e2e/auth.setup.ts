import { expect, test as setup } from '@playwright/test'

import { ACCOUNTS, fillLogin, PASSWORD, sessionFile, type Role } from './helpers'

for (const role of Object.keys(ACCOUNTS) as Role[]) {
  setup(`inicia sesión como ${role}`, async ({ page }) => {
    const { email, staff } = ACCOUNTS[role]
    await fillLogin(page, email, PASSWORD, staff)
    await expect(page).not.toHaveURL(/\/login/)
    await page.context().storageState({ path: sessionFile(role) })
  })
}
