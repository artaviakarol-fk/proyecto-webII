import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'

import { ApiError } from '@/services/http'
import TiendaView from '@/views/TiendaView.vue'

// A loose mock signature: the tests read call arguments of different shapes.
// eslint-disable-next-line @typescript-eslint/no-explicit-any
type AnyFn = (...args: any[]) => any

const api = vi.hoisted(() => ({
  listCatalog: vi.fn<AnyFn>(),
  listCatalogCategories: vi.fn<AnyFn>(),
  listReservations: vi.fn<AnyFn>(),
  reserve: vi.fn<AnyFn>(),
  cancelReservation: vi.fn<AnyFn>(),
  catalogPhoto: vi.fn<AnyFn>(),
  getPrepaidStatement: vi.fn<AnyFn>(),
  listWaitlist: vi.fn<AnyFn>(),
  joinWaitlist: vi.fn<AnyFn>(),
  leaveWaitlist: vi.fn<AnyFn>(),
}))
vi.mock('@/services/api', () => api)
const push = vi.hoisted(() => vi.fn<AnyFn>())
vi.mock('vue-router', () => ({ useRouter: () => ({ push }) }))

const product = {
  id: 'p1', nombre: 'Leche', categoria: 'Lácteos', precio_venta: 1200,
  disponible: 3, agotado: false, es_licor: false, foto: null,
}
const page = (data: unknown[]) => ({ data, meta: { pagina: 1, por_pagina: 24, total: data.length, ultima_pagina: 1 } })

beforeEach(() => {
  setActivePinia(createPinia())
  api.listReservations.mockResolvedValue({ data: [], total: 0 })
  api.listCatalogCategories.mockResolvedValue(['Abarrotes', 'Lácteos'])
  api.catalogPhoto.mockRejectedValue(new Error('sin foto'))
  api.getPrepaidStatement.mockResolvedValue({ saldo: 0, movimientos: [] })
  api.listWaitlist.mockResolvedValue([])
})

describe('TiendaView', () => {
  it('lists products with price and warns when few units are left', async () => {
    api.listCatalog.mockResolvedValue(page([product]))
    const w = mount(TiendaView)
    await flushPromises()
    expect(w.text()).toContain('Leche')
    expect(w.text()).toContain('Quedan 3')
  })

  it('filters the catalog by the category the cliente picks', async () => {
    api.listCatalog.mockResolvedValue(page([product]))
    const w = mount(TiendaView)
    await flushPromises()
    const lacteos = w.findAll('.cat').find((b) => b.text() === 'Lácteos')!
    await lacteos.trigger('click')
    await flushPromises()
    expect(api.listCatalog).toHaveBeenLastCalledWith('', 1, 'Lácteos')
  })

  it('adds one unit with + and then shows how many are in the cart', async () => {
    api.listCatalog.mockResolvedValue(page([product]))
    api.reserve.mockResolvedValue({ data: {} })
    const w = mount(TiendaView)
    await flushPromises()
    api.listReservations.mockResolvedValue({
      data: [{ id: 'r1', producto_id: 'p1', nombre: 'Leche', cantidad: 1, precio_unitario: 1200, subtotal: 1200, expira_en: '2099-01-01T00:00:00Z' }],
      total: 1200,
    })
    await w.find('.addbtn').trigger('click')
    await flushPromises()
    expect(api.reserve).toHaveBeenCalledWith('p1', 1)
    expect(w.find('.addbtn').exists()).toBe(false)
    expect(w.find('.stepper').text()).toContain('1')
  })

  it('holds one more unit with + and one less with −, replacing the reserva', async () => {
    api.listCatalog.mockResolvedValue(page([product]))
    api.listReservations.mockResolvedValue({
      data: [{ id: 'r1', producto_id: 'p1', nombre: 'Leche', cantidad: 2, precio_unitario: 1200, subtotal: 2400, expira_en: '2099-01-01T00:00:00Z' }],
      total: 2400,
    })
    api.reserve.mockResolvedValue({ data: {} })
    const w = mount(TiendaView)
    await flushPromises()
    expect(w.find('.stepper').text()).toContain('2')
    const [minus, plus] = w.findAll('.stepper button')
    await plus!.trigger('click')
    await flushPromises()
    expect(api.reserve).toHaveBeenLastCalledWith('p1', 3)
    await minus!.trigger('click')
    await flushPromises()
    expect(api.reserve).toHaveBeenLastCalledWith('p1', 1)
  })

  it('takes the product out of the cart when − leaves it at zero', async () => {
    api.listCatalog.mockResolvedValue(page([product]))
    api.listReservations.mockResolvedValue({
      data: [{ id: 'r1', producto_id: 'p1', nombre: 'Leche', cantidad: 1, precio_unitario: 1200, subtotal: 1200, expira_en: '2099-01-01T00:00:00Z' }],
      total: 1200,
    })
    api.cancelReservation.mockResolvedValue(undefined)
    const w = mount(TiendaView)
    await flushPromises()
    await w.find('.stepper button').trigger('click')
    await flushPromises()
    expect(api.cancelReservation).toHaveBeenCalledWith('r1')
  })

  it('shows the empty state', async () => {
    api.listCatalog.mockResolvedValue(page([]))
    const w = mount(TiendaView)
    await flushPromises()
    expect(w.text()).toContain('No hay productos')
  })

  it('shows the error with a retry', async () => {
    api.listCatalog.mockRejectedValue(new Error('Falló la red'))
    const w = mount(TiendaView)
    await flushPromises()
    expect(w.text()).toContain('Falló la red')
  })

  it('shows what the API says when someone else took the units (409)', async () => {
    api.listCatalog.mockResolvedValue(page([product]))
    api.reserve.mockRejectedValue(new ApiError(409, 'Solo quedan 1 unidades de Leche.'))
    const w = mount(TiendaView)
    await flushPromises()
    await w.find('.addbtn').trigger('click')
    await flushPromises()
    expect(w.text()).toContain('Solo quedan 1 unidades')
  })

  it('shows the balance of the cliente and its movements', async () => {
    api.listCatalog.mockResolvedValue(page([product]))
    api.getPrepaidStatement.mockResolvedValue({
      saldo: 2000,
      movimientos: [
        { id: 'm2', tipo: 'compra', monto: 3000, venta_id: 's1', fecha: '2026-12-02T16:12:00-06:00' },
        { id: 'm1', tipo: 'recarga', monto: 5000, venta_id: null, fecha: '2026-12-02T15:50:00-06:00' },
      ],
    })
    const w = mount(TiendaView)
    await flushPromises()
    expect(w.text()).toContain('Mi saldo')
    await w.find('.chip-saldo').trigger('click')
    expect(w.text()).toContain('Recarga en el súper')
    expect(w.text()).toContain('Compra')
  })

  it('lets the cliente wait for a sold-out product, choosing how many units', async () => {
    const soldOut = { ...product, disponible: 0, agotado: true }
    api.listCatalog.mockResolvedValue(page([soldOut]))
    api.joinWaitlist.mockResolvedValue({})
    const w = mount(TiendaView)
    await flushPromises()

    const notify = w.findAll('button').find((b) => b.text() === 'Avisarme cuando llegue')
    await notify!.trigger('click')
    await w.find('button[aria-label="Una unidad más"]').trigger('click')
    api.listWaitlist.mockResolvedValue([
      { id: 'w1', producto: { id: 'p1', nombre: 'Leche' }, cantidad: 2, estado: 'en_espera', posicion: 2,
        cantidad_ofrecida: null, oferta_expira_en: null, fecha: '2026-12-02T20:00:00-06:00' },
    ])
    await w.findAll('button').find((b) => b.text() === 'Anotarme en la fila')!.trigger('click')
    await flushPromises()

    expect(api.joinWaitlist).toHaveBeenCalledWith('p1', 2)
    expect(w.text()).toContain('En la fila · puesto 2 · pidió 2')
  })

  it('shows the error when the product can no longer be waited for', async () => {
    api.listCatalog.mockResolvedValue(page([{ ...product, disponible: 0, agotado: true }]))
    api.joinWaitlist.mockRejectedValue(new Error('Todavía quedan 3 unidades de Leche: resérvelo directamente.'))
    const w = mount(TiendaView)
    await flushPromises()
    await w.findAll('button').find((b) => b.text() === 'Avisarme cuando llegue')!.trigger('click')
    await w.findAll('button').find((b) => b.text() === 'Anotarme en la fila')!.trigger('click')
    await flushPromises()
    expect(w.text()).toContain('resérvelo directamente')
  })

  it('lets the cliente leave the line', async () => {
    api.listCatalog.mockResolvedValue(page([{ ...product, disponible: 0, agotado: true }]))
    api.listWaitlist.mockResolvedValue([
      { id: 'w1', producto: { id: 'p1', nombre: 'Leche' }, cantidad: 1, estado: 'en_espera', posicion: 1,
        cantidad_ofrecida: null, oferta_expira_en: null, fecha: '2026-12-02T20:00:00-06:00' },
    ])
    api.leaveWaitlist.mockResolvedValue(undefined)
    const w = mount(TiendaView)
    await flushPromises()
    api.listWaitlist.mockResolvedValue([])
    await w.findAll('button').find((b) => b.text() === 'Salir de la fila')!.trigger('click')
    await flushPromises()
    expect(api.leaveWaitlist).toHaveBeenCalledWith('w1')
    expect(w.text()).toContain('Avisarme cuando llegue')
  })

  it('tells the cliente when its units arrived and takes it to pay', async () => {
    api.listCatalog.mockResolvedValue(page([product]))
    api.listWaitlist.mockResolvedValue([
      { id: 'w1', producto: { id: 'p1', nombre: 'Leche entera 1 L' }, cantidad: 2, estado: 'ofrecida', posicion: null,
        cantidad_ofrecida: 2, oferta_expira_en: new Date(Date.now() + 10 * 60_000).toISOString(), fecha: '2026-12-02T20:00:00-06:00' },
    ])
    const w = mount(TiendaView)
    await flushPromises()
    expect(w.text()).toContain('Llegó Leche entera 1 L')
    expect(w.text()).toContain('Le apartamos 2 unidades')
    await w.findAll('button').find((b) => b.text() === 'Pagar ahora')!.trigger('click')
    expect(push).toHaveBeenCalledWith({ name: 'pago' })
  })
})
