<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue'

import { listReminders, markReminderRead } from '@/services/api'
import type { Reminder } from '@/services/types'

// The reminders are delivered by the queue at 7 a. m.; the bell looks for new ones every minute while it is open.
const REFRESH_MS = 60_000

const reminders = ref<Reminder[]>([])
const open = ref(false)
const error = ref<string | null>(null)
let timer: ReturnType<typeof setInterval> | undefined

const unread = computed(() => reminders.value.filter((r) => r.leido_en === null).length)

/** Loads the latest reminders; a failure keeps the previous list and shows a short message inside the panel. */
async function load() {
  try {
    reminders.value = await listReminders()
    error.value = null
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'No se pudieron cargar los recordatorios'
  }
}

/** Writes the day of the reminder the way the administration reads it: "mié 9 dic". */
function day(date: string): string {
  return new Date(`${date}T12:00:00-06:00`).toLocaleDateString('es-CR', { weekday: 'short', day: 'numeric', month: 'short', timeZone: 'America/Costa_Rica' })
}

/** The headline of a reminder: what to do and when. */
function title(r: Reminder): string {
  const when = r.anticipacion === 'dia_antes' ? 'Mañana' : 'Hoy'
  return r.tipo === 'pedido' ? `${when} hay que pedir a ${r.proveedor}` : `${when} llega la entrega de ${r.proveedor}`
}

/** Marks a reminder as read when the administration opens it. */
async function read(reminder: Reminder) {
  if (reminder.leido_en !== null) return
  try {
    await markReminderRead(reminder.id)
    reminder.leido_en = new Date().toISOString()
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'No se pudo marcar como leído'
  }
}

onMounted(() => {
  void load()
  timer = setInterval(() => void load(), REFRESH_MS)
})
onUnmounted(() => clearInterval(timer))
</script>

<template>
  <div class="bell-wrap">
    <button
      class="cartbtn"
      type="button"
      :aria-label="`Recordatorios: ${unread} ${unread === 1 ? 'nuevo' : 'nuevos'}`"
      :aria-expanded="open"
      @click="open = !open"
    >
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
        <path d="M6 8a6 6 0 1 1 12 0c0 7 3 9 3 9H3s3-2 3-9" />
        <path d="M10.3 21a1.94 1.94 0 0 0 3.4 0" />
      </svg>
      <span v-if="unread > 0" class="badge">{{ unread }}</span>
    </button>
    <div v-if="open" class="card bell-panel" aria-label="Recordatorios de pedidos a proveedores">
      <p v-if="error" class="error-text" role="alert">{{ error }}</p>
      <p v-if="reminders.length === 0" class="muted">No hay recordatorios. Agende pedidos en "Pedidos" y le avisamos a las 7:00 a. m.</p>
      <ul v-else>
        <li v-for="r in reminders" :key="r.id" :class="{ unread: r.leido_en === null }">
          <button type="button" class="item" @click="read(r)">
            <b>{{ title(r) }}</b>
            <small>{{ r.detalle ? `${r.detalle} · ` : '' }}{{ r.tipo === 'pedido' ? 'pedido' : 'entrega' }} el {{ day(r.fecha) }}</small>
          </button>
        </li>
      </ul>
    </div>
  </div>
</template>

<style scoped>
.bell-wrap { position: relative; }
.bell-panel { position: absolute; right: 0; top: calc(100% + 0.4rem); width: min(360px, 90vw); z-index: 20; max-height: 60vh; overflow: auto; }
ul { list-style: none; margin: 0; padding: 0; }
li { border-bottom: 1px solid var(--border); }
.item { display: grid; gap: 0.1rem; width: 100%; text-align: left; padding: 0.5rem 0.2rem; border: 0; background: transparent; box-shadow: none; color: var(--texto); }
li:not(.unread) .item { color: var(--suave); }
li.unread b::before { content: ''; display: inline-block; width: 0.45rem; height: 0.45rem; margin-right: 0.4rem; border-radius: 50%; background: var(--bad); vertical-align: middle; }
small { color: var(--suave); }
</style>
