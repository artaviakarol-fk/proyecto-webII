<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'

import DayInput from '@/components/DayInput.vue'
import StateBox from '@/components/StateBox.vue'
import { useAsync } from '@/composables/useAsync'
import { dailyClosing } from '@/services/api'
import { formatMoney } from '@/utils/money'

const fecha = ref('')
const { data, loading, error, run } = useAsync(() => dailyClosing(fecha.value || undefined), () => `cierre:${fecha.value}`)

const methods = computed(() => {
  const totals = data.value?.totales
  return totals
    ? [
        { label: 'Efectivo', value: totals.efectivo },
        { label: 'Tarjeta', value: totals.tarjeta },
        { label: 'SINPE Móvil', value: totals.sinpe_movil },
        { label: 'Fiado', value: totals.fiado },
        { label: 'Saldo prepagado', value: totals.saldo },
      ]
    : []
})

onMounted(run)
watch(fecha, run)
</script>

<template>
  <section class="card">
    <h1>Cierre diario</h1>
    <label>Fecha <DayInput v-model="fecha" /></label>
    <StateBox
      :loading="loading"
      :error="error"
      :empty="data?.cantidad_ventas === 0 && data?.recargas_saldo.cantidad === 0"
      empty-text="No hubo ventas ni recargas en esta fecha."
      @retry="run"
    >
      <div v-if="data">
        <p class="muted">{{ data.fecha }} · {{ data.cantidad_ventas }} ventas</p>
        <table>
          <tbody>
            <tr v-for="m in methods" :key="m.label">
              <th>{{ m.label }}</th>
              <td>{{ formatMoney(m.value) }}</td>
            </tr>
            <tr class="total">
              <th>Total</th>
              <td>{{ formatMoney(data.total) }}</td>
            </tr>
          </tbody>
        </table>
        <table class="aparte" aria-label="Efectivo de recargas">
          <tbody>
            <tr>
              <th>Recargas de saldo ({{ data.recargas_saldo.cantidad }})</th>
              <td>{{ formatMoney(data.recargas_saldo.total) }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </StateBox>
  </section>
</template>

<style scoped>
/* The closing is a narrow report: the card is centered and the tables fill it, so no dead space is left at the sides. */
.card { max-width: 640px; margin-inline: auto; }
h1 { text-align: center; }
label { display: flex; align-items: center; justify-content: center; gap: 0.6rem; }
.muted { text-align: center; }
table { border-collapse: collapse; width: 100%; margin-top: 0.5rem; }
/* The lines go on the rows, so they reach both edges of the table. */
tr { border-bottom: 1px solid var(--border); }
th, td { border-bottom: 0; padding: 0.55rem 0; }
th { text-align: left; }
td { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
.total { font-weight: 700; }
.aparte { margin-top: 1rem; }
.nota { font-size: 0.85rem; margin-top: 0.25rem; }
</style>
