<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'

import MoneyFigure from '@/components/MoneyFigure.vue'
import PayMethod from '@/components/PayMethod.vue'
import StateBox from '@/components/StateBox.vue'
import { useAsync } from '@/composables/useAsync'
import { getSale, liveBoard } from '@/services/api'
import { describeEvent, listenToNegocio, type ConnectionState, type LiveConnection } from '@/services/realtime'
import type { Sale } from '@/services/types'
import { useSessionStore } from '@/stores/session'
import { formatMoney } from '@/utils/money'
import { paymentLabel } from '@/utils/register'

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

// The sale whose lines are open under its row; a second click on it closes them.
const openSaleId = ref<string | null>(null)
const saleDetail = ref<Sale | null>(null)
const detailLoading = ref(false)
const detailError = ref<string | null>(null)

const STATE_TEXT: Record<ConnectionState, string> = {
  conectando: 'Conectando…',
  'en-vivo': 'En vivo',
  'sin-conexion': 'Sin conexión: los números se actualizan al recargar',
  apagado: 'Sin tiempo real: los números se actualizan al recargar',
}

const METHOD_TEXT: Record<string, string> = {
  efectivo: 'Efectivo',
  tarjeta: 'Tarjeta',
  sinpe_movil: 'SINPE Móvil',
  fiado: 'Fiado',
  saldo: 'Saldo prepagado',
}

const cards = computed(() =>
  data.value
    ? [
        { label: 'Ventas cobradas hoy', value: String(data.value.ventas_cobradas) },
        { label: 'Total vendido hoy', value: formatMoney(data.value.total_ventas), amount: data.value.total_ventas },
        { label: 'Reservas activas', value: String(data.value.reservas_activas) },
        { label: 'Fiado pendiente', value: formatMoney(data.value.fiado_pendiente), amount: data.value.fiado_pendiente },
      ]
    : [],
)

/** Bars of the low stock: the fewer units left, the shorter the bar; a sold-out product has no bar and shows red. */
const lowStock = computed(() => {
  const items = data.value?.stock_bajo ?? []
  const max = Math.max(1, ...items.map((p) => p.disponible))
  return items.map((p) => ({ ...p, width: p.disponible === 0 ? '0%' : `${Math.max(6, Math.round((p.disponible / max) * 100))}%` }))
})

/** Several events of one sale come together: the numbers are reloaded once, a moment after the last one. */
function refreshSoon(): void {
  if (refreshTimer) clearTimeout(refreshTimer)
  refreshTimer = setTimeout(() => void run(), 600)
}

function time(iso: string): string {
  return new Date(iso).toLocaleTimeString('es-CR', { hour: 'numeric', minute: '2-digit' })
}

async function toggleDetail(saleId: string): Promise<void> {
  if (openSaleId.value === saleId) {
    openSaleId.value = null
    saleDetail.value = null
    detailError.value = null
    return
  }
  openSaleId.value = saleId
  saleDetail.value = null
  detailError.value = null
  detailLoading.value = true
  try {
    const sale = await getSale(saleId)
    // The user may have closed it or opened another sale while this one loaded.
    if (openSaleId.value === saleId) saleDetail.value = sale
  } catch (e) {
    if (openSaleId.value === saleId) detailError.value = e instanceof Error ? e.message : 'No se pudo cargar la venta'
  } finally {
    detailLoading.value = false
  }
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
  <div class="tablero">
    <section class="card" aria-label="Resumen del día">
      <header class="head">
        <h1>Tablero en vivo</h1>
        <span class="estado" :class="state" role="status">
          <span class="punto" aria-hidden="true"></span>{{ STATE_TEXT[state] }}
        </span>
      </header>

      <StateBox :loading="loading && !data" :error="error" @retry="run">
        <div v-if="data" class="kpis">
          <div v-for="c in cards" :key="c.label" class="kpi">
            <span class="muted">{{ c.label }}</span>
            <strong><MoneyFigure v-if="c.amount !== undefined" :value="c.amount" /><template v-else>{{ c.value }}</template></strong>
          </div>
        </div>
      </StateBox>
    </section>

    <template v-if="data">
      <div class="row">
        <section class="card" aria-label="Últimas ventas">
          <h2>Últimas ventas</h2>
          <p v-if="data.ultimas_ventas.length === 0" class="muted">Todavía no hay ventas hoy.</p>
          <div v-else class="table-wrap">
            <table>
              <thead>
                <tr><th>Hora</th><th>Cajero</th><th class="money">Total</th><th>Pago</th><th></th></tr>
              </thead>
              <tbody>
                <template v-for="v in data.ultimas_ventas" :key="v.venta_id">
                  <tr :class="{ anulada: v.estado === 'anulada', abierta: openSaleId === v.venta_id }">
                    <td class="muted">{{ time(v.momento) }}</td>
                    <td>{{ v.cajero }}</td>
                    <td class="money">{{ formatMoney(v.total) }}</td>
                    <td>
                      <template v-if="v.estado === 'anulada'">Anulada</template>
                      <PayMethod v-else :method="v.metodo_pago" :label="METHOD_TEXT[v.metodo_pago] ?? v.metodo_pago" />
                    </td>
                    <td class="action">
                      <button type="button" class="ghost sm" @click="toggleDetail(v.venta_id)">
                        {{ openSaleId === v.venta_id ? 'Ocultar detalle' : 'Ver detalle' }}
                      </button>
                    </td>
                  </tr>
                  <tr v-if="openSaleId === v.venta_id" class="detail">
                    <td colspan="5">
                      <p v-if="detailLoading" class="muted" role="status">Cargando…</p>
                      <p v-else-if="detailError" class="error-text" role="alert">{{ detailError }}</p>
                      <template v-else-if="saleDetail">
                        <ul class="lines">
                          <li v-for="line in saleDetail.lineas" :key="line.producto_id">
                            {{ line.cantidad }} × {{ line.nombre }} <span>{{ formatMoney(line.subtotal) }}</span>
                          </li>
                        </ul>
                        <p class="muted">
                          Cobro: {{ paymentLabel(saleDetail) }}
                          <template v-if="saleDetail.referencia_pago"> · Referencia {{ saleDetail.referencia_pago }}</template>
                        </p>
                      </template>
                    </td>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>
        </section>

        <section class="card" aria-label="Stock bajo">
          <h2>Stock bajo</h2>
          <p class="muted sub">Unidades disponibles</p>
          <p v-if="lowStock.length === 0" class="muted">Ningún producto está por acabarse.</p>
          <ul v-else class="bars">
            <li v-for="p in lowStock" :key="p.producto_id">
              <span class="name">{{ p.nombre }}</span>
              <span class="track" aria-hidden="true">
                <span class="fill" :class="{ low: p.disponible > 0 }" :style="{ width: p.width }"></span>
              </span>
              <strong class="value" :class="{ agotado: p.disponible === 0 }">{{ p.disponible }}</strong>
            </li>
          </ul>
        </section>
      </div>

      <div class="row single">
        <section class="card activity" :class="{ quiet: feed.length === 0 }" aria-label="Actividad">
          <h2>Actividad en vivo</h2>
          <p v-if="feed.length === 0" class="muted">Sin novedades por ahora: aquí aparece lo que pase en la caja y en la tienda.</p>
          <ul v-else class="feed">
            <li v-for="f in feed" :key="f.id">
              <span class="muted">{{ time(f.at) }}</span> {{ f.text }}
            </li>
          </ul>
        </section>
      </div>
    </template>
  </div>
</template>

<style scoped>
.tablero { display: grid; gap: 1rem; }
.head { display: flex; align-items: center; justify-content: space-between; gap: 1rem; flex-wrap: wrap; }
.estado { display: inline-flex; align-items: center; gap: 0.4rem; font-size: 0.9rem; }
.punto { width: 0.6rem; height: 0.6rem; border-radius: 50%; background: var(--muted, #999); }
.en-vivo .punto { background: #1f9d55; }
.sin-conexion .punto { background: #d9534f; }
.kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 0.75rem; margin-top: 1rem; }
.kpi { display: flex; flex-direction: column; gap: 0.25rem; padding: 0.85rem 0.9rem; border: 1px solid var(--border-soft); border-radius: var(--r-md); background: var(--bg-field); }
.kpi strong { font-size: 1.4rem; }
.row { display: grid; grid-template-columns: minmax(0, 1.5fr) minmax(0, 1fr); gap: 1rem; align-items: start; }
.row.single { grid-template-columns: minmax(0, 1fr); }
h2 { font-size: 1.05rem; margin-bottom: 0.2rem; }
.sub { margin: 0 0 0.9rem; font-size: 0.85rem; }

/* Bar chart: name, bar and units left. */
.bars { list-style: none; padding: 0; margin: 0; display: grid; gap: 0.7rem; }
.bars li { display: grid; grid-template-columns: minmax(7rem, 1.1fr) minmax(0, 1.4fr) 2.5rem; align-items: center; gap: 0.6rem; }
.name { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.track { height: 0.8rem; border-radius: 999px; background: var(--arena); overflow: hidden; }
.fill { display: block; height: 100%; border-radius: 999px; background: var(--verde-claro); }
.fill.low { background: var(--naranja); }
.value { text-align: right; font-weight: 700; }
.agotado { color: var(--bad); }

table { border-collapse: collapse; width: 100%; }
th { text-align: left; font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.03em; color: var(--suave); }
th, td { padding: 0.6rem 0.4rem 0.6rem 0; border-bottom: 1px solid var(--border); }
.num { text-align: center; }
.action { text-align: right; white-space: nowrap; }
.anulada { text-decoration: line-through; opacity: 0.7; }
tr.abierta { background: var(--verde-suave); }
.detail td { background: var(--arena-suave); padding: 0.6rem 0.8rem; }
.lines { list-style: none; margin: 0 0 0.4rem; padding: 0; display: grid; gap: 0.25rem; }
.lines li { display: flex; justify-content: space-between; gap: 1rem; }
.feed { list-style: none; padding: 0; margin: 0; display: flex; flex-direction: column; gap: 0.45rem; }

@media (max-width: 900px) {
  .row, .row.single { grid-template-columns: minmax(0, 1fr); }
}
.activity.quiet { display: flex; align-items: center; gap: 0.4rem 1rem; flex-wrap: wrap; padding-block: 0.7rem; }
.activity.quiet h2 { margin: 0; font-size: 1rem; }
.activity.quiet p { margin: 0; font-size: 0.85rem; }
/* Five short columns in a narrow card: it only slides once the card is really narrow. */
.table-wrap > table { min-width: 440px; }
</style>
