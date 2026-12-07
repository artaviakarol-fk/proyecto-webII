<script setup lang="ts">
import { ref } from 'vue'

import { topUpBalance } from '@/services/api'
import type { TopUp } from '@/services/types'
import { formatMoney } from '@/utils/money'

// Quick amounts the cashier taps instead of typing; the field still takes any amount from ₡100 to ₡500 000.
const quick = [2000, 5000, 10000]

const correo = ref('')
const monto = ref<number | null>(null)
const busy = ref(false)
const error = ref<string | null>(null)
const last = ref<TopUp | null>(null)

/** Loads the cash the cliente gave into its prepaid balance and shows what it had and what it has now. */
async function topUp() {
  if (busy.value || monto.value === null) return
  busy.value = true
  error.value = null
  try {
    last.value = await topUpBalance(correo.value.trim(), monto.value)
    correo.value = ''
    monto.value = null
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'No se pudo registrar la recarga'
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <div class="saldo">
    <form class="card block" aria-label="Recargar saldo" @submit.prevent="topUp">
      <h1>Recargar saldo</h1>
      <label>
        Correo del cliente
        <input v-model="correo" type="email" required autocomplete="off" placeholder="cliente@correo.com" />
      </label>
      <label>
        Monto recibido en efectivo
        <input v-model.number="monto" type="number" min="100" max="500000" step="1" required />
      </label>
      <div class="quick" role="group" aria-label="Montos rápidos">
        <button v-for="amount in quick" :key="amount" type="button" class="sm" @click="monto = amount">
          {{ formatMoney(amount) }}
        </button>
      </div>
      <p v-if="error" class="error-text" role="alert">{{ error }}</p>
      <button class="primary" type="submit" :disabled="busy">{{ busy ? 'Guardando…' : 'Registrar recarga' }}</button>
    </form>

    <aside v-if="last" class="card" aria-label="Recarga registrada" role="status">
      <p class="ok">Recarga registrada</p>
      <h2>{{ last.cliente.nombre }}</h2>
      <p class="muted">{{ last.cliente.correo }}</p>
      <table>
        <tbody>
          <tr><th>Tenía</th><td>{{ formatMoney(last.saldo_anterior) }}</td></tr>
          <tr><th>Recargó</th><td>+ {{ formatMoney(last.monto) }}</td></tr>
          <tr class="total"><th>Saldo ahora</th><td>{{ formatMoney(last.saldo) }}</td></tr>
        </tbody>
      </table>
    </aside>
  </div>
</template>

<style scoped>
.saldo { display: grid; grid-template-columns: minmax(0, 1fr) 320px; gap: 1rem; align-items: start; max-width: 900px; margin: 0 auto; }
.saldo:not(:has(> aside)) { grid-template-columns: minmax(0, 1fr); }
.block { display: grid; gap: 0.7rem; }
.block label { display: grid; gap: 0.25rem; }
.quick { display: flex; gap: 0.5rem; flex-wrap: wrap; }
.ok { color: var(--verde-medio); font-weight: 600; margin: 0; }
table { border-collapse: collapse; width: 100%; margin-top: 0.5rem; }
/* The lines go on the rows, not on the cells, so they reach both edges of the card. */
tr { border-bottom: 1px solid var(--border); }
th, td { border-bottom: 0; padding: 0.55rem 0; }
th { text-align: left; font-weight: 400; }
td { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
.total { font-weight: 700; }
.total th { font-weight: 700; }
@media (max-width: 800px) { .saldo { grid-template-columns: 1fr; } }
</style>
