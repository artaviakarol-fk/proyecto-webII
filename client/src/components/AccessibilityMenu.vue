<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue'

import {
  aids,
  resetAppearance,
  setTextScale,
  setTheme,
  TEXT_SCALES,
  textScale,
  theme,
  toggleAid,
  type Aid,
} from '@/composables/useAppearance'
import { canSpeak, readableTarget, speak, speaking, stopSpeaking, textOf } from '@/composables/useSpeech'

// In the header (pages with the menu) or floating in the corner (login and registration).
defineProps<{ inHeader?: boolean }>()

const open = ref(false)
const panel = ref<HTMLElement | null>(null)
const toggle = ref<HTMLButtonElement | null>(null)

// The aids that stay in the menu, each with its name, what it does and a line icon (paths in a 24×24 box).
const OPTIONS: { aid: Aid | 'dark'; label: string; hint: string; icon: string[] }[] = [
  { aid: 'dark', label: 'Modo oscuro', hint: 'Fondo oscuro, cansa menos la vista', icon: ['M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5z'] },
  { aid: 'contrast', label: 'Alto contraste', hint: 'Negro y amarillo, para ver mejor', icon: ['M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18z', 'M12 3v18', 'M12 7h4', 'M12 11h6', 'M12 15h5'] },
  { aid: 'legible', label: 'Letra fácil de leer', hint: 'Letras más claras y separadas', icon: ['M4 20l5-14h2l5 14', 'M6.5 14h7', 'M17 20v-6a2 2 0 0 1 4 0v6'] },
  { aid: 'still', label: 'Pausar animaciones', hint: 'Quita los movimientos de la pantalla', icon: ['M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18z', 'M10 9v6', 'M14 9v6'] },
  ...(canSpeak()
    ? [{ aid: 'speech' as const, label: 'Leer en voz alta', hint: 'Lee lo que toque en la pantalla', icon: ['M4 9v6h4l5 4V5L8 9z', 'M16 9a4 4 0 0 1 0 6', 'M19 6a8 8 0 0 1 0 12'] }]
    : []),
]

const isOn = (aid: Aid | 'dark') => (aid === 'dark' ? theme.value === 'dark' : aids[aid])

function choose(aid: Aid | 'dark') {
  if (aid === 'dark') setTheme(theme.value === 'dark' ? 'light' : 'dark')
  else toggleAid(aid)
  if (aid === 'speech') {
    if (aids.speech) speak('Lectura en voz alta activada. Toque o recorra con el teclado cualquier texto para escucharlo.')
    else stopSpeaking()
  }
}

/** Reads the main content of the page, from its title down. */
function readPage() {
  const main = document.querySelector('main') ?? document.body
  speak(main.innerText)
}

// With "Leer en voz alta" on, what is touched or reached with the keyboard is read.
function onReadClick(event: MouseEvent) {
  if (!aids.speech) return
  const target = readableTarget(event.target)
  if (target) speak(textOf(target))
}
function onReadFocus(event: FocusEvent) {
  if (!aids.speech) return
  const target = readableTarget(event.target)
  if (target) speak(textOf(target))
}

async function show(value: boolean) {
  open.value = value
  await nextTick()
  if (value) panel.value?.querySelector<HTMLButtonElement>('button')?.focus()
  else toggle.value?.focus()
}

function onKey(event: KeyboardEvent) {
  if (event.key === 'Escape' && open.value) void show(false)
}

onMounted(() => {
  document.addEventListener('keydown', onKey)
  document.addEventListener('click', onReadClick, true)
  document.addEventListener('focusin', onReadFocus)
})
onBeforeUnmount(() => {
  document.removeEventListener('keydown', onKey)
  document.removeEventListener('click', onReadClick, true)
  document.removeEventListener('focusin', onReadFocus)
  stopSpeaking()
})
</script>

<template>
  <div class="acc" :class="{ 'acc-in-header': inHeader }">
    <button
      ref="toggle"
      class="acc-toggle"
      type="button"
      aria-label="Accesibilidad"
      :aria-expanded="open"
      aria-controls="acc-panel"
      @click="show(!open)"
    >
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <circle cx="12" cy="12" r="10" />
        <circle cx="12" cy="7" r="1.4" fill="currentColor" />
        <path d="M7.5 10l4.5 1 4.5-1M12 11v4M12 15l-2.5 4M12 15l2.5 4" />
      </svg>
    </button>
    <div v-if="open" id="acc-panel" ref="panel" class="acc-panel" role="dialog" aria-label="Opciones de accesibilidad">
      <div class="acc-head">
        <b>Accesibilidad</b>
        <button class="acc-close" type="button" aria-label="Cerrar" @click="show(false)">×</button>
      </div>
      <div class="acc-size" role="group" aria-labelledby="acc-size-label">
        <span id="acc-size-label">Tamaño del texto</span>
        <div class="acc-seg">
          <button
            v-for="(scale, i) in TEXT_SCALES"
            :key="scale"
            type="button"
            :class="{ on: textScale === scale }"
            :style="{ fontSize: `${0.7 + i * 0.12}rem` }"
            :aria-label="`Texto al ${scale}%`"
            :aria-pressed="textScale === scale"
            @click="setTextScale(scale)"
          >
            A
          </button>
        </div>
      </div>
      <ul class="acc-list">
        <li v-for="option in OPTIONS" :key="option.aid">
          <button
            type="button"
            class="acc-opt"
            role="switch"
            :aria-checked="isOn(option.aid)"
            @click="choose(option.aid)"
          >
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path v-for="d in option.icon" :key="d" :d="d" />
            </svg>
            <span class="acc-text"><b>{{ option.label }}</b><small>{{ option.hint }}</small></span>
            <span class="acc-switch" :class="{ on: isOn(option.aid) }" aria-hidden="true" />
          </button>
        </li>
      </ul>
      <div class="acc-foot">
        <button class="acc-reset link" type="button" @click="stopSpeaking(); resetAppearance()">Restablecer</button>
        <button v-if="canSpeak()" class="sm" type="button" @click="speaking ? stopSpeaking() : readPage()">
          {{ speaking ? 'Detener la lectura' : 'Leer esta página' }}
        </button>
      </div>
    </div>
  </div>
</template>
