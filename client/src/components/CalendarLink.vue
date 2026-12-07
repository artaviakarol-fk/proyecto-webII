<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { getCalendarLink, linkCalendar, unlinkCalendar } from '@/services/api'
import type { CalendarLink } from '@/services/types'

const emit = defineEmits<{ linked: [] }>()

const link = ref<CalendarLink | null>(null)
const calendarId = ref('')
const busy = ref(false)
const copied = ref(false)
const message = ref<{ kind: 'ok' | 'error'; text: string } | null>(null)

async function load() {
  try {
    link.value = await getCalendarLink()
  } catch {
    link.value = null
  }
}

/** The API asks Google first: a calendar that is not shared with the account is refused with a clear message. */
async function connect() {
  busy.value = true
  message.value = null
  try {
    link.value = await linkCalendar(calendarId.value.trim())
    calendarId.value = ''
    message.value = { kind: 'ok', text: 'Calendario conectado. Sus pedidos aparecen ahí en unos segundos.' }
    emit('linked')
  } catch (e) {
    message.value = { kind: 'error', text: e instanceof Error ? e.message : 'No se pudo conectar el calendario' }
  } finally {
    busy.value = false
  }
}

async function disconnect() {
  busy.value = true
  message.value = null
  try {
    await unlinkCalendar()
    await load()
    message.value = { kind: 'ok', text: 'Calendario desconectado. Los eventos que ya estaban se quedan en Google.' }
    emit('linked')
  } catch (e) {
    message.value = { kind: 'error', text: e instanceof Error ? e.message : 'No se pudo desconectar el calendario' }
  } finally {
    busy.value = false
  }
}

async function copyAccount() {
  if (!link.value?.cuenta_servicio) return
  try {
    await navigator.clipboard.writeText(link.value.cuenta_servicio)
    copied.value = true
    setTimeout(() => (copied.value = false), 2000)
  } catch {
    /* clipboard unavailable: the address is still on screen */
  }
}

onMounted(load)
</script>

<template>
  <section v-if="link" class="card cal" aria-label="Google Calendar">
    <h2>Google Calendar</h2>

    <p v-if="!link.disponible" class="muted">Google Calendar no está configurado en este servidor. Los pedidos y los recordatorios funcionan igual.</p>

    <template v-else-if="link.calendario_id">
      <p>
        Sus pedidos se escriben en el calendario <code>{{ link.calendario_id }}</code>: un evento el día de hacer el pedido y otro el día de la entrega.
      </p>
      <button type="button" class="sm" :disabled="busy" @click="disconnect">Desconectar</button>
    </template>

    <form v-else class="connect" @submit.prevent="connect">
      <p>Vea sus pedidos en el Google Calendar del celular, junto con su agenda:</p>
      <ol>
        <li>Cree un calendario en Google Calendar, por ejemplo "Pedidos del súper".</li>
        <li>
          En su configuración, compártalo con
          <code>{{ link.cuenta_servicio }}</code>
          <button type="button" class="sm link" @click="copyAccount">{{ copied ? 'Copiado' : 'Copiar' }}</button>
          con el permiso <b>Hacer cambios en los eventos</b>.
        </li>
        <li>En "Integrar el calendario", copie el <b>ID del calendario</b> y péguelo aquí.</li>
      </ol>
      <label>
        ID del calendario
        <input v-model="calendarId" required maxlength="255" placeholder="...@group.calendar.google.com" />
      </label>
      <button class="primary" type="submit" :disabled="busy || calendarId.trim() === ''">{{ busy ? 'Revisando con Google…' : 'Conectar calendario' }}</button>
    </form>

    <p v-if="message" :class="message.kind === 'ok' ? 'ok' : 'error-text'" role="status">{{ message.text }}</p>
  </section>
</template>

<style scoped>
.cal { display: grid; grid-template-columns: minmax(0, 1fr); gap: 0.6rem; }
.connect { display: grid; gap: 0.6rem; }
.connect ol { margin: 0; padding-left: 1.2rem; display: grid; gap: 0.35rem; }
.connect label { display: grid; gap: 0.25rem; }
code { word-break: break-all; background: var(--surface-2, rgba(0, 0, 0, 0.05)); padding: 0.05rem 0.3rem; border-radius: 4px; }
.link { margin-left: 0.3rem; }
.ok { color: var(--verde-medio); font-weight: 600; }
</style>
