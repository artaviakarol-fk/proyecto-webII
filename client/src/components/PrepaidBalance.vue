<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { useAsync } from '@/composables/useAsync'
import { getPrepaidStatement } from '@/services/api'
import { formatMoney } from '@/utils/money'

const statement = useAsync(getPrepaidStatement)
const open = ref(false)

const labels: Record<string, string> = { recarga: 'Recarga en el súper', compra: 'Compra', devolucion: 'Devolución' }

/** Writes when a movement happened, in the time of Costa Rica. */
function when(iso: string): string {
  return new Date(iso).toLocaleString('es-CR', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'America/Costa_Rica' })
}

onMounted(statement.run)
</script>

<template>
  <div v-if="statement.data.value" class="prepaid">
    <button type="button" class="chip-saldo" :aria-expanded="open" @click="open = !open">
      Mi saldo: <b>{{ formatMoney(statement.data.value.saldo) }}</b>
    </button>
    <div v-if="open" class="card history" aria-label="Movimientos de su saldo">
      <p v-if="statement.data.value.movimientos.length === 0" class="muted">
        Aún no tiene saldo. Recargue en efectivo en el súper y pague sus compras aquí.
      </p>
      <ul v-else>
        <li v-for="m in statement.data.value.movimientos" :key="m.id">
          <span>{{ labels[m.tipo] ?? m.tipo }} · <small class="muted">{{ when(m.fecha) }}</small></span>
          <b :class="m.tipo === 'compra' ? 'out' : 'in'">{{ m.tipo === 'compra' ? '−' : '+' }} {{ formatMoney(m.monto) }}</b>
        </li>
      </ul>
    </div>
  </div>
</template>

<style scoped>
.prepaid { position: relative; }
.chip-saldo { background: var(--verde-medio); color: #fff; border: 0; border-radius: var(--r-pill); padding: 0.4rem 0.9rem; }
.chip-saldo:hover:not(:disabled) { background: var(--verde-medio); color: #fff; }
html[data-contrast] .chip-saldo { background: #ffe600; color: #000; }
.history { position: absolute; right: 0; top: calc(100% + 0.4rem); width: min(360px, 90vw); z-index: 5; }
ul { list-style: none; margin: 0; padding: 0; }
li { display: flex; justify-content: space-between; align-items: baseline; gap: 0.8rem; padding: 0.5rem 0; border-bottom: 1px solid var(--border); }
li > span { flex: 1 1 auto; min-width: 0; }
li > b { flex: 0 0 auto; white-space: nowrap; }
.in { color: var(--verde-medio); }
[data-theme='dark'] .in { color: #74c69d; }
[data-theme='dark'] .out { color: #f4a3a3; }
.out { color: var(--bad); }
</style>
