import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

import ReminderBell from '@/components/ReminderBell.vue'
import PedidosView from '@/views/PedidosView.vue'

// eslint-disable-next-line @typescript-eslint/no-explicit-any
type AnyFn = (...args: any[]) => any

const api = vi.hoisted(() => ({
  listSupplierOrders: vi.fn<AnyFn>(),
  scheduleSupplierOrder: vi.fn<AnyFn>(),
  closeSupplierOrder: vi.fn<AnyFn>(),
  listReminders: vi.fn<AnyFn>(),
  markReminderRead: vi.fn<AnyFn>(),
  getCalendarLink: vi.fn<AnyFn>(),
  linkCalendar: vi.fn<AnyFn>(),
  unlinkCalendar: vi.fn<AnyFn>(),
}))
vi.mock('@/services/api', () => api)

const order = {
  id: 'o1', proveedor: 'Dos Pinos', detalle: 'Leche y queso', fecha_pedido: '2026-12-09', fecha_entrega: '2026-12-11',
  estado: 'programado', recordatorios: [{}, {}, {}, {}], calendario: 'sin_calendario',
}

beforeEach(() => {
  vi.clearAllMocks()
  api.listSupplierOrders.mockResolvedValue([order])
  api.getCalendarLink.mockResolvedValue({ calendario_id: null, cuenta_servicio: null, disponible: false })
})

describe('PedidosView', () => {
  it('lists the next orders with their actions', async () => {
    const w = mount(PedidosView)
    await flushPromises()
    expect(w.text()).toContain('Dos Pinos')
    expect(w.text()).toContain('Leche y queso')
    expect(w.text()).toContain('Recibido')
  })

  it('schedules an order and tells how many reminders it got', async () => {
    api.scheduleSupplierOrder.mockResolvedValue(order)
    const w = mount(PedidosView)
    await flushPromises()
    await w.find('input[placeholder="Dos Pinos"]').setValue(' Dos Pinos ')
    await w.find('input[placeholder="Leche y queso"]').setValue('')
    await w.find('form').trigger('submit')
    await flushPromises()
    expect(api.scheduleSupplierOrder).toHaveBeenCalledWith(expect.objectContaining({ proveedor: 'Dos Pinos', detalle: null }))
    expect(w.text()).toContain('Le recordamos 4 veces')
  })

  it('shows the error of the API', async () => {
    api.scheduleSupplierOrder.mockRejectedValue(new Error('La entrega no puede ser antes del día del pedido.'))
    const w = mount(PedidosView)
    await flushPromises()
    await w.find('input[placeholder="Dos Pinos"]').setValue('Bimbo')
    await w.find('form').trigger('submit')
    await flushPromises()
    expect(w.text()).toContain('La entrega no puede ser antes del día del pedido.')
  })

  it('marks an order as received', async () => {
    api.closeSupplierOrder.mockResolvedValue({ ...order, estado: 'recibido' })
    const w = mount(PedidosView, { global: { stubs: { RouterLink: true } } })
    await flushPromises()
    await w.findAll('button').find((b) => b.text() === 'Recibido')!.trigger('click')
    await flushPromises()
    expect(api.closeSupplierOrder).toHaveBeenCalledWith('o1', 'recibido')
    expect(w.text()).toContain('Falta sumar la mercadería al inventario')
  })
})

describe('ReminderBell', () => {
  const reminder = {
    id: 'r1', pedido_id: 'o1', proveedor: 'Dos Pinos', detalle: 'Leche y queso', tipo: 'pedido', anticipacion: 'dia_antes',
    fecha: '2026-12-09', enviado_en: '2026-12-08T07:00:00-06:00', leido_en: null,
  }

  it('counts the new reminders and marks one as read when opened', async () => {
    api.listReminders.mockResolvedValue([reminder, { ...reminder, id: 'r2', leido_en: '2026-12-07T08:00:00-06:00' }])
    api.markReminderRead.mockResolvedValue(undefined)
    const w = mount(ReminderBell)
    await flushPromises()
    expect(w.find('.badge').text()).toBe('1')

    await w.find('button.cartbtn').trigger('click')
    expect(w.text()).toContain('Mañana hay que pedir a Dos Pinos')
    await w.find('button.item').trigger('click')
    await flushPromises()
    expect(api.markReminderRead).toHaveBeenCalledWith('r1')
    expect(w.find('.badge').exists()).toBe(false)
    w.unmount()
  })
})
