import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

import OperationsCard from '@/components/OperationsCard.vue'

// eslint-disable-next-line @typescript-eslint/no-explicit-any
type AnyFn = (...args: any[]) => any

const api = vi.hoisted(() => ({ getOperationsPanel: vi.fn<AnyFn>() }))
vi.mock('@/services/api', () => api)

const QUIET = {
  estado: 'ok',
  base_de_datos: 'ok',
  cola: { estado: 'ok', pendientes: 0, fallidas: 0, espera_mas_antigua_s: null },
  errores_recientes: [],
  revisado_en: '2026-12-03T19:00:00-06:00',
}

beforeEach(() => vi.clearAllMocks())

describe('OperationsCard', () => {
  it('says everything is in order when the system is quiet', async () => {
    api.getOperationsPanel.mockResolvedValue(QUIET)
    const w = mount(OperationsCard)
    await flushPromises()
    expect(w.text()).toContain('Todo en orden')
    expect(w.text()).toContain('No hay trabajos fallidos.')
  })

  it('shows a delayed queue and the failed jobs with their error', async () => {
    api.getOperationsPanel.mockResolvedValue({
      ...QUIET,
      estado: 'degraded',
      cola: { estado: 'delayed', pendientes: 4, fallidas: 1, espera_mas_antigua_s: 380 },
      errores_recientes: [
        { id: '7', trabajo: 'SyncOrderReminders', cola: 'calendario', fallo_en: '2026-12-03T18:40:00-06:00', mensaje: 'Google no respondió' },
      ],
    })
    const w = mount(OperationsCard)
    await flushPromises()
    expect(w.text()).toContain('Con problemas')
    expect(w.text()).toContain('Atrasada')
    expect(w.text()).toContain('6 min 20 s')
    expect(w.text()).toContain('SyncOrderReminders')
    expect(w.text()).toContain('Google no respondió')
  })

  it('checks again when asked', async () => {
    api.getOperationsPanel.mockResolvedValue(QUIET)
    const w = mount(OperationsCard)
    await flushPromises()
    await w.find('button').trigger('click')
    expect(api.getOperationsPanel).toHaveBeenCalledTimes(2)
  })
})
