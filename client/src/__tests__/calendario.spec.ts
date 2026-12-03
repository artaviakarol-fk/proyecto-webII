import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

import CalendarLink from '@/components/CalendarLink.vue'
import PedidosView from '@/views/PedidosView.vue'

// eslint-disable-next-line @typescript-eslint/no-explicit-any
type AnyFn = (...args: any[]) => any

const api = vi.hoisted(() => ({
  getCalendarLink: vi.fn<AnyFn>(),
  linkCalendar: vi.fn<AnyFn>(),
  unlinkCalendar: vi.fn<AnyFn>(),
  listSupplierOrders: vi.fn<AnyFn>(),
  scheduleSupplierOrder: vi.fn<AnyFn>(),
  closeSupplierOrder: vi.fn<AnyFn>(),
}))
vi.mock('@/services/api', () => api)

const ACCOUNT = 'calendario-pedidos@minisuper-teresita.iam.gserviceaccount.com'
const CALENDAR = 'pedidos@group.calendar.google.com'

beforeEach(() => {
  vi.clearAllMocks()
  api.getCalendarLink.mockResolvedValue({ calendario_id: null, cuenta_servicio: ACCOUNT, disponible: true })
})

describe('CalendarLink', () => {
  it('explains how to share the calendar with the account of the system', async () => {
    const w = mount(CalendarLink)
    await flushPromises()
    expect(w.text()).toContain(ACCOUNT)
    expect(w.text()).toContain('Hacer cambios en los eventos')
    expect(w.find('button.primary').attributes('disabled')).toBeDefined()
  })

  it('connects the calendar and tells the page to reload the orders', async () => {
    api.linkCalendar.mockResolvedValue({ calendario_id: CALENDAR, cuenta_servicio: ACCOUNT, disponible: true })
    const w = mount(CalendarLink)
    await flushPromises()
    await w.find('input').setValue(`  ${CALENDAR} `)
    await w.find('form').trigger('submit')
    await flushPromises()
    expect(api.linkCalendar).toHaveBeenCalledWith(CALENDAR)
    expect(w.text()).toContain('Calendario conectado')
    expect(w.text()).toContain(CALENDAR)
    expect(w.emitted('linked')).toHaveLength(1)
  })

  it('shows why Google refused the calendar', async () => {
    api.linkCalendar.mockRejectedValue(new Error(`Google no nos deja escribir en ese calendario. Compártalo con ${ACCOUNT}`))
    const w = mount(CalendarLink)
    await flushPromises()
    await w.find('input').setValue(CALENDAR)
    await w.find('form').trigger('submit')
    await flushPromises()
    expect(w.text()).toContain('Google no nos deja escribir')
  })

  it('disconnects the calendar', async () => {
    api.getCalendarLink
      .mockResolvedValueOnce({ calendario_id: CALENDAR, cuenta_servicio: ACCOUNT, disponible: true })
      .mockResolvedValueOnce({ calendario_id: null, cuenta_servicio: ACCOUNT, disponible: true })
    api.unlinkCalendar.mockResolvedValue(undefined)
    const w = mount(CalendarLink)
    await flushPromises()
    await w.find('button.sm').trigger('click')
    await flushPromises()
    expect(api.unlinkCalendar).toHaveBeenCalled()
    expect(w.text()).toContain('Calendario desconectado')
  })

  it('says when the server has no Google Calendar', async () => {
    api.getCalendarLink.mockResolvedValue({ calendario_id: null, cuenta_servicio: null, disponible: false })
    const w = mount(CalendarLink)
    await flushPromises()
    expect(w.text()).toContain('no está configurado')
    expect(w.find('form').exists()).toBe(false)
  })
})

describe('PedidosView with the calendar', () => {
  it('shows how each order goes in the calendar', async () => {
    api.listSupplierOrders.mockResolvedValue([
      { id: 'a', proveedor: 'Dos Pinos', detalle: null, fecha_pedido: '2026-12-09', fecha_entrega: '2026-12-11', estado: 'programado', recordatorios: [], calendario: 'sincronizado' },
      { id: 'b', proveedor: 'Bimbo', detalle: null, fecha_pedido: '2026-12-09', fecha_entrega: '2026-12-11', estado: 'programado', recordatorios: [], calendario: 'fallido' },
    ])
    const w = mount(PedidosView)
    await flushPromises()
    expect(w.text()).toContain('✓ En el calendario')
    expect(w.text()).toContain('No llegó')
  })
})
