<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'

import StateBox from '@/components/StateBox.vue'
import { useAsync } from '@/composables/useAsync'
import { liveBoard } from '@/services/api'
import { describeEvent, listenToNegocio, type ConnectionState, type LiveConnection } from '@/services/realtime'
import { useSessionStore } from '@/stores/session'
import { formatMoney } from '@/utils/money'

interface FeedItem {
  id: number
  text: string
  at: string
}

const session = useSessionStore()
const { data, loading, error, run } = useAsync(liveBoard)
const state = ref<ConnectionState>('conectando')
const feed = ref<FeedItem[]>([])
let connection: LiveConnection | null = null
let refreshTimer: ReturnType<typeof setTimeout> | null = null
let nextId = 0

const STATE_TEXT: Record<ConnectionState, string> = {
  conectando: 'Conectando…',
  'en-vivo': 'En vivo',
  'sin-conexion': 'Sin conexión: los números se actualizan al recargar',
  apagado: 'Sin tiempo real: los números se actualizan al recargar',
}

const cards = computed(() =>
  data.value
    ? [
        { label: 'Ventas cobradas hoy', value: String(data.value.ventas_cobradas) },
        { label: 'Total vendido hoy', value: formatMoney(data.value.total_ventas) },
        { label: 'Reservas activas', value: String(data.value.reservas_activas) },
        { label: 'Fiado pendiente', value: formatMoney(data.value.fiado_pendiente) },
      ]
    : [],
)

/** Several events of one sale come together: the numbers are reloaded once, a moment after the last one. */
function refreshSoon(): void {
  if (refreshTimer) clearTimeout(refreshTimer)
  refreshTimer = setTimeout(() => void run(), 600)
}

function time(iso: string): string {
  return new Date(iso).toLocaleTimeString('es-CR', { hour: 'numeric', minute: '2-digit' })
}

onMounted(() => {
  void run()
  const negocioId = session.user?.negocio_id
  if (!negocioId) {
    state.value = 'apagado'
    return
  }
  connection = listenToNegocio(
    negocioId,
    (name, payload) => {
      const text = describeEvent(name, payload)
      if (text) feed.value = [{ id: nextId++, text, at: new Date().toISOString() }, ...feed.value].slice(0, 15)
      refreshSoon()
    },
    (s) => (state.value = s),
  )
})

onBeforeUnmount(() => {
  connection?.stop()
  if (refreshTimer) clearTimeout(refreshTimer)
})
</script>

<template>
  <section class="card">
    <header class="head">
      <h1>Tablero en vivo</h1>
      <span class="estado" :class="state" role="status">
        <span class="punto" aria-hidden="true"></span>{{ STATE_TEXT[state] }}
      </span>
    </header>

    <StateBox :loading="loading && !data" :error="error" @retry="run">
      <div v-if="data">
        <div class="kpis">
          <div v-for="c in cards" :key="c.label" class="kpi">
            <span class="muted">{{ c.label }}</span>
            <strong>{{ c.value }}</strong>
          </div>
        </div>

        <div class="cols">
          <section aria-label="Actividad">
            <h2>Actividad</h2>
            <p v-if="feed.length === 0" class="muted">Aquí aparece lo que pase en la caja y en la tienda mientras mira.</p>
            <ul v-else class="lista">
              <li v-for="f in feed" :key="f.id">
                <span class="muted">{{ time(f.at) }}</span> {{ f.text }}
              </li>
            </ul>
          </section>

          <section aria-label="Últimas ventas">
            <h2>Últimas ventas</h2>
            <p v-if="data.ultimas_ventas.length === 0" class="muted">Todavía no hay ventas hoy.</p>
            <table v-else>
              <tbody>
                <tr v-for="v in data.ultimas_ventas" :key="v.venta_id" :class="{ anulada: v.estado === 'anulada' }">
                  <td class="muted">{{ time(v.momento) }}</td>
                  <td>{{ v.cajero }}</td>
                  <td class="num">{{ formatMoney(v.total) }}</td>
                  <td>{{ v.estado === 'anulada' ? 'Anulada' : v.metodo_pago }}</td>
                </tr>
              </tbody>
            </table>
          </section>

          <section aria-label="Stock bajo">
            <h2>Stock bajo</h2>
            <p v-if="data.stock_bajo.length === 0" class="muted">Ningún producto está por acabarse.</p>
            <ul v-else class="lista">
              <li v-for="p in data.stock_bajo" :key="p.producto_id">
                {{ p.nombre }} <strong :class="{ agotado: p.disponible === 0 }">{{ p.disponible }}</strong>
              </li>
            </ul>
          </section>
        </div>
      </div>
    </StateBox>
  </section>
</template>

<style scoped>
.head { display: flex; align-items: center; justify-content: space-between; gap: 1rem; flex-wrap: wrap; }
.estado { display: inline-flex; align-items: center; gap: 0.4rem; font-size: 0.9rem; }
.punto { width: 0.6rem; height: 0.6rem; border-radius: 50%; background: var(--muted, #999); }
.en-vivo .punto { background: #1f9d55; }
.sin-conexion .punto { background: #d9534f; }
.kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 0.75rem; margin: 1rem 0; }
.kpi { display: flex; flex-direction: column; gap: 0.25rem; padding: 0.75rem; border: 1px solid var(--border); border-radius: 8px; }
.kpi strong { font-size: 1.4rem; }
.cols { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 1.25rem; }
h2 { font-size: 1rem; margin-bottom: 0.5rem; }
.lista { list-style: none; padding: 0; margin: 0; display: flex; flex-direction: column; gap: 0.35rem; }
.lista li { display: flex; justify-content: space-between; gap: 0.5rem; }
table { border-collapse: collapse; width: 100%; }
td { padding: 0.3rem 0.4rem 0.3rem 0; }
.num { text-align: right; }
.anulada { text-decoration: line-through; opacity: 0.7; }
.agotado { color: #d9534f; }
</style>
