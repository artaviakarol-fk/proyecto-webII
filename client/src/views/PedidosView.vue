<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import CalendarLink from '@/components/CalendarLink.vue'
import StateBox from '@/components/StateBox.vue'
import { useAsync } from '@/composables/useAsync'
import { closeSupplierOrder, listSupplierOrders, scheduleSupplierOrder } from '@/services/api'

const showClosed = ref(false)
const orders = useAsync(() => listSupplierOrders(showClosed.value), () => `pedidos:${showClosed.value}`)

// Today in Costa Rica, the earliest day an order can be scheduled for.
const today = new Date().toLocaleDateString('en-CA', { timeZone: 'America/Costa_Rica' })

const form = ref({ proveedor: '', detalle: '', fecha_pedido: today, fecha_entrega: today })
const busy = ref(false)
const message = ref<{ kind: 'ok' | 'error'; text: string } | null>(null)

const statusLabel: Record<string, string> = { programado: 'Programado', recibido: 'Recibido', cancelado: 'Cancelado' }

// How each order goes in the Google Calendar of the negocio; nothing is shown when there is no calendar.
const calendarLabel: Record<string, { text: string; title: string; kind: string }> = {
  pendiente: { text: 'Enviando…', title: 'Se está escribiendo en Google Calendar', kind: 'wait' },
  sincronizado: { text: '✓ En el calendario', title: 'Está en Google Calendar', kind: 'ok' },
  fallido: { text: 'No llegó', title: 'Google Calendar no respondió; lo volvemos a intentar cada hora', kind: 'bad' },
}

/** Writes a day as "mié 9 dic". */
function day(date: string): string {
  return new Date(`${date}T12:00:00-06:00`).toLocaleDateString('es-CR', { weekday: 'short', day: 'numeric', month: 'short', timeZone: 'America/Costa_Rica' })
}

/** Schedules the order; the API queues its reminders for 7 a. m. of each day. */
async function schedule() {
  busy.value = true
  message.value = null
  try {
    const order = await scheduleSupplierOrder({
      proveedor: form.value.proveedor.trim(),
      detalle: form.value.detalle.trim() === '' ? null : form.value.detalle.trim(),
      fecha_pedido: form.value.fecha_pedido,
      fecha_entrega: form.value.fecha_entrega,
    })
    message.value = { kind: 'ok', text: `Pedido a ${order.proveedor} agendado. Le recordamos ${order.recordatorios.length} veces.` }
    form.value = { proveedor: '', detalle: '', fecha_pedido: today, fecha_entrega: today }
    await orders.run()
  } catch (e) {
    message.value = { kind: 'error', text: e instanceof Error ? e.message : 'No se pudo agendar el pedido' }
  } finally {
    busy.value = false
  }
}

// The supplier of the order just received: its merchandise still has to be added to the stock in Bodega.
const received = ref<string | null>(null)

/** Marks the order as received or cancels it; its pending reminders are discarded. */
async function close(orderId: string, how: 'recibido' | 'cancelar', proveedor: string) {
  busy.value = true
  message.value = null
  received.value = null
  try {
    await closeSupplierOrder(orderId, how)
    if (how === 'recibido') received.value = proveedor
    await orders.run()
  } catch (e) {
    message.value = { kind: 'error', text: e instanceof Error ? e.message : 'No se pudo cambiar el pedido' }
  } finally {
    busy.value = false
  }
}

function toggleClosed() {
  showClosed.value = !showClosed.value
  void orders.run()
}

onMounted(orders.run)
</script>

<template>
  <div class="pedidos">
    <form class="card block" aria-label="Agendar pedido a proveedor" @submit.prevent="schedule">
      <h1>Agendar pedido a proveedor</h1>
      <div class="grid">
        <label>Proveedor <input v-model="form.proveedor" required maxlength="120" placeholder="Dos Pinos" /></label>
        <label>Qué se pide (opcional) <input v-model="form.detalle" maxlength="500" placeholder="Leche y queso" /></label>
        <label>Fecha del pedido <input v-model="form.fecha_pedido" type="date" :min="today" required /></label>
        <label>Fecha de entrega <input v-model="form.fecha_entrega" type="date" :min="form.fecha_pedido" required /></label>
      </div>
      <p v-if="message" :class="message.kind === 'ok' ? 'ok' : 'error-text'" role="status">{{ message.text }}</p>
      <button class="primary" type="submit" :disabled="busy">{{ busy ? 'Guardando…' : 'Agendar pedido' }}</button>
    </form>

    <CalendarLink @linked="orders.run" />

    <section class="card">
      <div class="head">
        <h2>{{ showClosed ? 'Todos los pedidos' : 'Próximos pedidos' }}</h2>
        <button type="button" class="sm" @click="toggleClosed">{{ showClosed ? 'Ver solo los próximos' : 'Ver también los cerrados' }}</button>
      </div>
      <p v-if="received" class="ok" role="status">
        Pedido de {{ received }} recibido. Falta sumar la mercadería al inventario.
        <RouterLink :to="{ path: '/bodega', query: { tab: 'entrada', proveedor: received } }">Registrar la mercadería</RouterLink>
      </p>
      <StateBox
        :loading="orders.loading.value && !orders.data.value"
        :error="orders.error.value"
        :empty="orders.data.value?.length === 0"
        empty-text="No hay pedidos agendados."
        @retry="orders.run"
      >
        <div class="table-wrap">
          <table>
            <thead>
              <tr><th>Proveedor</th><th>Pedir</th><th>Llega</th><th>Estado</th><th>Calendario</th><th></th></tr>
            </thead>
            <tbody>
              <tr v-for="o in orders.data.value ?? []" :key="o.id">
                <td>
                  {{ o.proveedor }}
                  <small v-if="o.detalle" class="muted block-small">{{ o.detalle }}</small>
                </td>
                <td>{{ day(o.fecha_pedido) }}</td>
                <td>
                  {{ day(o.fecha_entrega) }}
                  <span v-if="o.fecha_entrega === today && o.estado === 'programado'" class="chip">hoy</span>
                </td>
                <td>{{ statusLabel[o.estado] ?? o.estado }}</td>
                <td>
                  <span v-if="calendarLabel[o.calendario]" class="cal-state" :class="calendarLabel[o.calendario]?.kind" :title="calendarLabel[o.calendario]?.title">
                    {{ calendarLabel[o.calendario]?.text }}
                  </span>
                </td>
                <td class="actions">
                  <template v-if="o.estado === 'programado'">
                    <button type="button" class="sm" :disabled="busy" @click="close(o.id, 'recibido', o.proveedor)">Recibido</button>
                    <button type="button" class="sm" :disabled="busy" @click="close(o.id, 'cancelar', o.proveedor)">Cancelar</button>
                  </template>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </StateBox>
    </section>
  </div>
</template>

<style scoped>
.pedidos { display: grid; gap: 1rem; max-width: 960px; margin: 0 auto; }
.block { display: grid; gap: 0.7rem; }
.grid { display: grid; grid-template-columns: 1fr 1fr; gap: 0.7rem; }
.grid label { display: grid; gap: 0.25rem; }
.head { display: flex; justify-content: space-between; align-items: center; gap: 0.5rem; }
table { border-collapse: collapse; width: 100%; }
th, td { text-align: left; padding: 0.65rem 0.5rem; border-bottom: 1px solid var(--border); vertical-align: top; }
.block-small { display: block; }
.actions { white-space: nowrap; }
.actions button + button { margin-left: 0.4rem; }
.chip { margin-left: 0.3rem; padding: 0.05rem 0.5rem; border-radius: 999px; background: var(--verde-suave); color: var(--verde-oscuro); font-size: 0.75rem; }
.ok { color: var(--verde-medio); font-weight: 600; }
.cal-state { font-size: 0.8rem; white-space: nowrap; }
.cal-state.ok { color: var(--verde-medio); }
.cal-state.wait { color: var(--muted, #777); }
.cal-state.bad { color: #c0392b; font-weight: 600; }
@media (max-width: 700px) { .grid { grid-template-columns: 1fr; } }
</style>
