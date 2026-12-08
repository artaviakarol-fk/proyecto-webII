import { ref, shallowRef } from 'vue'

/**
 * What the screens already loaded, by key. When a person comes back to a screen, the last data is shown at once
 * and the fresh data replaces it a moment later, so moving between screens does not start from a blank "Cargando…".
 * It is emptied when the session closes, so one account never sees what another one loaded.
 */
const cache = new Map<string, unknown>()

/** The unit tests run without the cache, so each test starts clean; the cache has its own test. */
export const asyncCache = { enabled: import.meta.env.MODE !== 'test' }

export function clearAsyncCache(): void {
  cache.clear()
}

/**
 * Runs an async call and keeps its data, loading state and error.
 * With `key` (a function, because it usually depends on the search or the page), the last data of that key is shown
 * while the call runs again: "loading" is only true when there is nothing to show yet.
 */
export function useAsync<T>(fn: () => Promise<T>, key?: () => string) {
  const cacheKey = () => (asyncCache.enabled && key ? key() : undefined)

  const first = cacheKey()
  const data = shallowRef<T | null>(first === undefined ? null : ((cache.get(first) as T | undefined) ?? null))
  const loading = ref(false)
  const error = ref<string | null>(null)

  async function run(): Promise<void> {
    const k = cacheKey()
    if (k !== undefined) {
      const known = cache.get(k) as T | undefined
      if (known !== undefined) data.value = known
    }
    loading.value = k === undefined || data.value === null
    error.value = null
    try {
      data.value = await fn()
      if (k !== undefined) cache.set(k, data.value)
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Ocurrió un error inesperado'
    } finally {
      loading.value = false
    }
  }

  return { data, loading, error, run }
}
