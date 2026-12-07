<script setup lang="ts">
import { ref, watch } from 'vue'

/**
 * A day written as dd/mm/aaaa, as it is read in Costa Rica, whatever the language of the browser. The model is the
 * day as the API wants it (aaaa-mm-dd), or '' while it is empty or incomplete. The calendar button opens the picker
 * of the browser.
 */
const model = defineModel<string>({ default: '' })
defineProps<{ label?: string }>()

const text = ref(toText(model.value))
const picker = ref<HTMLInputElement | null>(null)

function toText(iso: string): string {
  const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso)
  return m ? `${m[3]}/${m[2]}/${m[1]}` : ''
}

function toIso(value: string): string {
  const m = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec(value)
  if (!m) return ''
  const [, d, mo, y] = m
  const date = new Date(Number(y), Number(mo) - 1, Number(d))
  const valid = date.getFullYear() === Number(y) && date.getMonth() === Number(mo) - 1 && date.getDate() === Number(d)
  return valid ? `${y}-${mo}-${d}` : ''
}

/** Puts the slashes while the person types only the numbers. */
function onInput(event: Event) {
  const digits = (event.target as HTMLInputElement).value.replace(/\D/g, '').slice(0, 8)
  const parts = [digits.slice(0, 2), digits.slice(2, 4), digits.slice(4, 8)].filter(Boolean)
  text.value = parts.join('/')
  const iso = toIso(text.value)
  if (iso || digits.length === 0) model.value = iso
}

function openPicker() {
  const input = picker.value
  if (!input) return
  if (typeof input.showPicker === 'function') input.showPicker()
  else input.click()
}

watch(model, (iso) => {
  if (iso !== toIso(text.value)) text.value = toText(iso)
})
</script>

<template>
  <span class="day-input">
    <input
      :value="text"
      type="text"
      inputmode="numeric"
      placeholder="dd/mm/aaaa"
      maxlength="10"
      :aria-label="label"
      @input="onInput"
    />
    <button type="button" class="day-pick" aria-label="Elegir en el calendario" @click="openPicker">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <rect x="3.5" y="5" width="17" height="15" rx="2" /><path d="M3.5 10h17M8 3v4M16 3v4" />
      </svg>
    </button>
    <input ref="picker" v-model="model" class="day-native" type="date" tabindex="-1" aria-hidden="true" />
  </span>
</template>

<style scoped>
.day-input { position: relative; display: inline-flex; align-items: center; }
.day-input input[type='text'] { width: 10.5rem; padding-right: 2.6rem; font-variant-numeric: tabular-nums; }
.day-pick, .day-pick:hover:not(:disabled) { position: absolute; right: 0.35rem; width: 2rem; height: 2rem; padding: 0; border: 0; border-radius: 50%; background: transparent; color: var(--verde-medio); box-shadow: none; }
.day-pick:hover:not(:disabled) { background: var(--verde-suave); }
.day-pick svg { width: 1.15rem; height: 1.15rem; }
.day-native { position: absolute; right: 0; bottom: 0; width: 1px; height: 1px; opacity: 0; pointer-events: none; border: 0; padding: 0; }
</style>
