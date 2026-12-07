import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import DayInput from '@/components/DayInput.vue'

describe('day input in dd/mm/aaaa', () => {
  it('writes the slashes and gives the day as the API wants it', async () => {
    const w = mount(DayInput, { props: { modelValue: '', 'onUpdate:modelValue': (v: string) => w.setProps({ modelValue: v }) } })
    const input = w.find('input[type="text"]')
    await input.setValue('07122026')
    expect((input.element as HTMLInputElement).value).toBe('07/12/2026')
    expect(w.props('modelValue')).toBe('2026-12-07')
  })

  it('ignores a day that does not exist', async () => {
    const w = mount(DayInput, { props: { modelValue: '', 'onUpdate:modelValue': (v: string) => w.setProps({ modelValue: v }) } })
    await w.find('input[type="text"]').setValue('31022026')
    expect(w.props('modelValue')).toBe('')
  })

  it('shows a day that comes from outside in dd/mm/aaaa', () => {
    const w = mount(DayInput, { props: { modelValue: '2026-01-05' } })
    expect((w.find('input[type="text"]').element as HTMLInputElement).value).toBe('05/01/2026')
  })
})
