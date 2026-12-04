<script setup lang="ts">
import { onMounted } from 'vue'

import StateBox from '@/components/StateBox.vue'
import { useAsync } from '@/composables/useAsync'
import { getOperationsPanel } from '@/services/api'
import { formatDay } from '@/utils/subscription'

const panel = useAsync(getOperationsPanel)
onMounted(panel.run)

const QUEUE = {
  ok: { label: 'Al día', tone: '' },
  delayed: { label: 'Atrasada', tone: 'warn' },
  unavailable: { label: 'No se puede leer', tone: 'bad' },
} as const

/** "3 min 20 s": how long the oldest job has been waiting. */
function waiting(seconds: number | null): string {
  if (seconds === null || seconds <= 0) return 'nada esperando'
  if (seconds < 60) return `${seconds} s`
  return `${Math.floor(seconds / 60)} min ${seconds % 60} s`
}
</script>

<template>
  <section class="card operacion">
    <div class="head">
      <h2>Operación</h2>
      <button class="sm" type="button" :disabled="panel.loading.value" @click="panel.run">Revisar de nuevo</button>
    </div>
    <StateBox :loading="panel.loading.value && !panel.data.value" :error="panel.error.value" @retry="panel.run">
      <template v-if="panel.data.value">
        <p>
          <span class="chip" :class="{ bad: panel.data.value.estado !== 'ok' }">
            {{ panel.data.value.estado === 'ok' ? 'Todo en orden' : 'Con problemas' }}
          </span>
          <span class="muted small"> Revisado {{ formatDay(panel.data.value.revisado_en) }}</span>
        </p>
        <ul class="checks">
          <li>
            Base de datos
            <span class="chip" :class="{ bad: panel.data.value.base_de_datos !== 'ok' }">
              {{ panel.data.value.base_de_datos === 'ok' ? 'Responde' : 'No responde' }}
            </span>
          </li>
          <li>
            Cola de trabajos
            <span class="chip" :class="QUEUE[panel.data.value.cola.estado].tone">{{ QUEUE[panel.data.value.cola.estado].label }}</span>
          </li>
          <li>Pendientes <b>{{ panel.data.value.cola.pendientes }}</b> <span class="muted small">({{ waiting(panel.data.value.cola.espera_mas_antigua_s) }})</span></li>
          <li>Fallidos <b>{{ panel.data.value.cola.fallidas }}</b></li>
        </ul>
        <h3>Errores recientes</h3>
        <p v-if="panel.data.value.errores_recientes.length === 0" class="muted">No hay trabajos fallidos.</p>
        <ul v-else class="errors">
          <li v-for="error in panel.data.value.errores_recientes" :key="error.id">
            <b>{{ error.trabajo }}</b> <span class="muted small">· cola {{ error.cola }} · {{ formatDay(error.fallo_en) }}</span>
            <div class="small">{{ error.mensaje }}</div>
          </li>
        </ul>
      </template>
    </StateBox>
  </section>
</template>

<style scoped>
.head { display: flex; justify-content: space-between; align-items: center; gap: 0.5rem; }
.checks, .errors { list-style: none; margin: 0.5rem 0; padding: 0; display: grid; gap: 0.4rem; }
.errors li { padding-top: 0.4rem; border-top: 1px solid var(--border); }
.small { font-size: 0.82rem; margin: 0; }
</style>
