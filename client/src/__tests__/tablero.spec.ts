import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { describeEvent } from '@/services/realtime'
import { useSessionStore } from '@/stores/session'
import TableroView from '@/views/TableroView.vue'

// eslint-disable-next-line @typescript-eslint/no-explicit-any
type AnyFn = (...args: any[]) => any

const api = vi.hoisted(() => ({ liveBoard: vi.fn<AnyFn>(), getSale: vi.fn<AnyFn>() }))
vi.mock('@/services/api', () => api)

const live = vi.hoisted(() => ({
  onEvent: null as null | ((name: string, payload: Record<string, unknown>) => void),
  stop: vi.fn<() => void>(),
}))
vi.mock('@/services/realtime', async (original) => ({
  ...(await original<typeof import('@/services/realtime')>()),
  listenToNegocio: vi.fn<AnyFn>((_id: string, onEvent: AnyFn, onState: AnyFn) => {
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

const saleDetail = {
  id: 'v1',
  estado: 'cobrada',
  total: 2000,
  metodo_pago: 'efectivo',
  origen_pago: null,
  referencia_pago: null,
  creada_en: '2026-12-02T15:00:00Z',
  anulada_en: null,
  cajero: { nombre: 'Caja Uno' },
  lineas: [{ producto_id: 'p1', nombre: 'Leche entera 1 L', cantidad: 2, subtotal: 2000 }],
}

beforeEach(() => {
  vi.useFakeTimers({ shouldAdvanceTime: true })
  vi.clearAllMocks()
  setActivePinia(createPinia())
  // eslint-disable-next-line @typescript-eslint/no-explicit-any
  useSessionStore().user = { negocio_id: 'n1' } as any
  api.liveBoard.mockResolvedValue(board)
  api.getSale.mockResolvedValue(saleDetail)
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

  it('draws the low stock as bars, with the sold out products in red', async () => {
    api.liveBoard.mockResolvedValue({
      ...board,
      stock_bajo: [
        { producto_id: 'p1', nombre: 'Leche entera 1 L', disponible: 0 },
        { producto_id: 'p2', nombre: 'Café molido 250 g', disponible: 3 },
      ],
    })
    const w = mount(TableroView)
    await flushPromises()
    const section = w.get('[aria-label="Stock bajo"]')
    expect(section.findAll('.fill')).toHaveLength(2)
    expect(section.findAll('.agotado')).toHaveLength(1)
    expect(section.text()).toContain('Café molido 250 g')
  })

  it('opens the lines of a sale and closes them with a second click', async () => {
    const w = mount(TableroView)
    await flushPromises()
    const button = () => w.get('[aria-label="Últimas ventas"] button')
    expect(button().text()).toBe('Ver detalle')

    await button().trigger('click')
    await flushPromises()
    expect(api.getSale).toHaveBeenCalledWith('v1')
    expect(w.get('[aria-label="Últimas ventas"]').text()).toContain('2 × Leche entera 1 L')
    expect(button().text()).toBe('Ocultar detalle')

    await button().trigger('click')
    await flushPromises()
    expect(w.get('[aria-label="Últimas ventas"]').text()).not.toContain('2 × Leche entera 1 L')
    expect(button().text()).toBe('Ver detalle')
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
