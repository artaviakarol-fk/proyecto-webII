import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { describeEvent } from '@/services/realtime'
import { useSessionStore } from '@/stores/session'
import TableroView from '@/views/TableroView.vue'

// eslint-disable-next-line @typescript-eslint/no-explicit-any
type AnyFn = (...args: any[]) => any

const api = vi.hoisted(() => ({ liveBoard: vi.fn<AnyFn>() }))
vi.mock('@/services/api', () => api)

const live = vi.hoisted(() => ({
  onEvent: null as null | ((name: string, payload: Record<string, unknown>) => void),
  stop: vi.fn(),
}))
vi.mock('@/services/realtime', async (original) => ({
  ...(await original<typeof import('@/services/realtime')>()),
  listenToNegocio: vi.fn((_id: string, onEvent: AnyFn, onState: AnyFn) => {
    live.onEvent = onEvent
    onState('en-vivo')
    return { stop: live.stop }
  }),
}))

const board = {
  fecha: '2026-12-02',
  ventas_cobradas: 3,
  total_ventas: 7500,
  reservas_activas: 1,
  fiado_pendiente: 12000,
  ultimas_ventas: [
    { venta_id: 'v1', estado: 'cobrada', total: 2000, metodo_pago: 'efectivo', cajero: 'Caja Uno', momento: '2026-12-02T15:00:00Z' },
  ],
  stock_bajo: [{ producto_id: 'p1', nombre: 'Leche entera 1 L', disponible: 0 }],
}

beforeEach(() => {
  vi.useFakeTimers({ shouldAdvanceTime: true })
  vi.clearAllMocks()
  setActivePinia(createPinia())
  // eslint-disable-next-line @typescript-eslint/no-explicit-any
  useSessionStore().user = { negocio_id: 'n1' } as any
  api.liveBoard.mockResolvedValue(board)
})

afterEach(() => vi.useRealTimers())

describe('TableroView', () => {
  it('shows how the day stands', async () => {
    const w = mount(TableroView)
    await flushPromises()
    expect(w.text()).toContain('En vivo')
    expect(w.text()).toContain('Ventas cobradas hoy')
    expect(w.text()).toContain('3')
    expect(w.text()).toContain('Caja Uno')
    expect(w.text()).toContain('Leche entera 1 L')
  })

  it('adds what happens to the feed and reloads the numbers once', async () => {
    const w = mount(TableroView)
    await flushPromises()
    live.onEvent?.('venta.cobrada', { venta_id: 'v2', total: 1500, metodo_pago: 'sinpe_movil' })
    live.onEvent?.('stock.actualizado', { producto_ids: ['p1'] })
    await flushPromises()
    expect(w.text()).toContain('Venta cobrada por')
    expect(w.text()).toContain('SINPE Móvil')

    vi.advanceTimersByTime(700)
    await flushPromises()
    expect(api.liveBoard).toHaveBeenCalledTimes(2)
  })

  it('stops listening when leaving the page', async () => {
    const w = mount(TableroView)
    await flushPromises()
    w.unmount()
    expect(live.stop).toHaveBeenCalled()
  })
})

describe('describeEvent', () => {
  it('describes each movement in words', () => {
    expect(describeEvent('venta.anulada', { total: 2000 })).toContain('Venta anulada por')
    expect(describeEvent('reserva.creada', { cantidad: 2 })).toBe('Nueva reserva de 2 unidades desde la tienda')
    expect(describeEvent('reserva.creada', { cantidad: 1 })).toBe('Nueva reserva de 1 unidad desde la tienda')
    expect(describeEvent('reserva.cancelada', {})).toBe('Una reserva se canceló')
    expect(describeEvent('stock.actualizado', { producto_ids: [] })).toBeNull()
  })
})
