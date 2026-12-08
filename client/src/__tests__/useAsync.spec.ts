import { afterEach, beforeEach, describe, expect, it } from 'vitest'

import { asyncCache, clearAsyncCache, useAsync } from '@/composables/useAsync'

describe('useAsync with cache', () => {
  beforeEach(() => {
    asyncCache.enabled = true
    clearAsyncCache()
  })
  afterEach(() => {
    asyncCache.enabled = false
    clearAsyncCache()
  })

  it('without a key it shows "loading" on every run', async () => {
    const call = useAsync(async () => 1)
    const pending = call.run()
    expect(call.loading.value).toBe(true)
    await pending
    expect(call.loading.value).toBe(false)
    expect(call.data.value).toBe(1)
  })

  it('the first load of a key shows "loading"; coming back shows the last data at once, with no "loading"', async () => {
    const first = useAsync(async () => ['viejo'], () => 'pantalla')
    const firstRun = first.run()
    expect(first.loading.value).toBe(true)
    await firstRun

    const second = useAsync(async () => ['nuevo'], () => 'pantalla')
    expect(second.data.value).toEqual(['viejo'])
    const secondRun = second.run()
    expect(second.loading.value).toBe(false)
    expect(second.data.value).toEqual(['viejo'])
    await secondRun
    expect(second.data.value).toEqual(['nuevo'])
  })

  it('each key has its own data', async () => {
    const a = useAsync(async () => 'a', () => 'clave-a')
    await a.run()
    const b = useAsync(async () => 'b', () => 'clave-b')
    expect(b.data.value).toBeNull()
  })

  it('closing the session empties the cache, so another account does not see it', async () => {
    const a = useAsync(async () => 'secreto', () => 'clave')
    await a.run()
    clearAsyncCache()
    const b = useAsync(async () => 'otro', () => 'clave')
    expect(b.data.value).toBeNull()
  })

  it('an error keeps what was on screen and reports the error', async () => {
    const ok = useAsync(async () => 'datos', () => 'clave')
    await ok.run()
    const failing = useAsync(async (): Promise<string> => { throw new Error('sin conexión') }, () => 'clave')
    await failing.run()
    expect(failing.error.value).toBe('sin conexión')
    expect(failing.data.value).toBe('datos')
  })
})
