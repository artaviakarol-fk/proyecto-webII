import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import ConfirmDialog from '@/components/ConfirmDialog.vue'

describe('confirmation before locking someone out', () => {
  const props = { title: '¿Apagar este negocio?', message: 'Nadie podrá entrar.', confirmLabel: 'Sí, apagar' }

  it('confirms only with the danger button', async () => {
    const w = mount(ConfirmDialog, { props, attachTo: document.body })
    await w.findAll('button').find((b) => b.text() === 'Sí, apagar')!.trigger('click')
    expect(w.emitted('confirm')).toHaveLength(1)
    w.unmount()
  })

  it('starts on Cancelar and cancels with Escape', async () => {
    const w = mount(ConfirmDialog, { props, attachTo: document.body })
    await new Promise((r) => setTimeout(r))
    expect(document.activeElement?.textContent).toBe('Cancelar')
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))
    expect(w.emitted('cancel')).toHaveLength(1)
    expect(w.emitted('confirm')).toBeUndefined()
    w.unmount()
  })
})
