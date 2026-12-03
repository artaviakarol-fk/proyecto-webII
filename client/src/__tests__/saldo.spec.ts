import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

import SaldoView from '@/views/SaldoView.vue'

// eslint-disable-next-line @typescript-eslint/no-explicit-any
type AnyFn = (...args: any[]) => any

const api = vi.hoisted(() => ({ topUpBalance: vi.fn<AnyFn>() }))
vi.mock('@/services/api', () => api)

const receipt = {
  id: 'm1',
  cliente: { id: 'c1', nombre: 'Ana Mora', correo: 'ana@cliente.test' },
  monto: 5000,
  saldo_anterior: 1000,
  saldo: 6000,
  fecha: '2026-12-02T15:00:00-06:00',
}

beforeEach(() => vi.clearAllMocks())

describe('SaldoView', () => {
  it('tops up the balance of the cliente and shows what it has now', async () => {
    api.topUpBalance.mockResolvedValue(receipt)
    const w = mount(SaldoView)
    await w.find('input[type="email"]').setValue(' ana@cliente.test ')
    await w.find('input[type="number"]').setValue(5000)
    await w.find('form').trigger('submit')
    await flushPromises()
    expect(api.topUpBalance).toHaveBeenCalledWith('ana@cliente.test', 5000)
    expect(w.text()).toContain('Recarga registrada')
    expect(w.text()).toContain('Ana Mora')
    expect(w.text()).toMatch(/Saldo ahora\s*₡\s?6[\s.,]?000/)
  })

  it('fills the amount with a quick button', async () => {
    api.topUpBalance.mockResolvedValue(receipt)
    const w = mount(SaldoView)
    await w.find('input[type="email"]').setValue('ana@cliente.test')
    await w.findAll('.quick button')[1]!.trigger('click')
    await w.find('form').trigger('submit')
    await flushPromises()
    expect(api.topUpBalance).toHaveBeenCalledWith('ana@cliente.test', 5000)
  })

  it('shows the error of the API and keeps what was typed', async () => {
    api.topUpBalance.mockRejectedValue(new Error('No hay un cliente activo con ese correo en este negocio.'))
    const w = mount(SaldoView)
    await w.find('input[type="email"]').setValue('nadie@cliente.test')
    await w.find('input[type="number"]').setValue(2000)
    await w.find('form').trigger('submit')
    await flushPromises()
    expect(w.text()).toContain('No hay un cliente activo con ese correo')
    expect((w.find('input[type="email"]').element as HTMLInputElement).value).toBe('nadie@cliente.test')
    expect(w.text()).not.toContain('Recarga registrada')
  })
})
