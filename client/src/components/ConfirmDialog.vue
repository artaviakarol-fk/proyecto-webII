<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue'

/** Asks "are you sure?" before an action that locks someone out, such as turning off an account or a negocio. */
defineProps<{ title: string; message: string; confirmLabel: string }>()
const emit = defineEmits<{ confirm: []; cancel: [] }>()

const cancelButton = ref<HTMLButtonElement | null>(null)

function onKey(event: KeyboardEvent) {
  if (event.key === 'Escape') emit('cancel')
}

onMounted(async () => {
  document.addEventListener('keydown', onKey)
  await nextTick()
  // The safe choice has the focus, so an Enter by mistake does not lock anybody out.
  cancelButton.value?.focus()
})
onBeforeUnmount(() => document.removeEventListener('keydown', onKey))
</script>

<template>
  <div class="confirm-overlay" @click.self="emit('cancel')">
    <div class="card confirm-card" role="alertdialog" aria-modal="true" aria-labelledby="confirm-title" aria-describedby="confirm-text">
      <h2 id="confirm-title">{{ title }}</h2>
      <p id="confirm-text">{{ message }}</p>
      <div class="confirm-actions">
        <button ref="cancelButton" type="button" @click="emit('cancel')">Cancelar</button>
        <button class="danger-solid" type="button" @click="emit('confirm')">{{ confirmLabel }}</button>
      </div>
    </div>
  </div>
</template>

<style scoped>
.confirm-overlay { position: fixed; inset: 0; z-index: 200; display: grid; place-items: center; padding: 1rem; background: rgba(20, 17, 14, 0.5); }
.confirm-card { width: min(420px, 100%); display: grid; gap: 0.6rem; }
.confirm-card h2 { font-size: 1.2rem; margin: 0; }
.confirm-card p { margin: 0; color: var(--suave); }
.confirm-actions { display: flex; justify-content: flex-end; gap: 0.6rem; flex-wrap: wrap; margin-top: 0.4rem; }
.danger-solid, .danger-solid:hover:not(:disabled) { background: var(--bad); border-color: var(--bad); color: #fff; }
.danger-solid:hover:not(:disabled) { filter: brightness(0.9); }
</style>
