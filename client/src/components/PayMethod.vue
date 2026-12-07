<script setup lang="ts">
import { computed } from 'vue'

/** How a sale was paid, with a small icon so each method is told apart at a glance. */
const props = defineProps<{ method: string; label: string }>()

const ICONS: Record<string, string[]> = {
  efectivo: ['M3 7h18v10H3z', 'M12 9.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5z', 'M6 10v4M18 10v4'],
  tarjeta: ['M3 6h18v12H3z', 'M3 10h18', 'M7 15h3'],
  sinpe_movil: ['M8 3h8a1 1 0 0 1 1 1v16a1 1 0 0 1-1 1H8a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1z', 'M11 18h2'],
  fiado: ['M6 3h9l3 3v15H6z', 'M9 10h6M9 14h6M9 18h3'],
  saldo: ['M4 7h14a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H4z', 'M4 7l11-3v3', 'M16 13h1'],
}
const icon = computed(() => ICONS[props.method] ?? ICONS.efectivo)
</script>

<template>
  <span class="pay" :class="`pay-${method}`">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <path v-for="d in icon" :key="d" :d="d" />
    </svg>
    {{ label }}
  </span>
</template>

<style scoped>
.pay { display: inline-flex; align-items: center; gap: 0.4rem; }
.pay svg { width: 1.15rem; height: 1.15rem; flex-shrink: 0; padding: 0.2rem; box-sizing: content-box; border-radius: 6px; }
.pay-efectivo svg { color: #2f6b4f; background: #e3efe7; }
.pay-tarjeta svg { color: #2c5a8a; background: #e2ecf7; }
.pay-sinpe_movil svg { color: #6b3fa0; background: #efe6f8; }
.pay-fiado svg { color: #8a5a00; background: #fff1cf; }
.pay-saldo svg { color: #8e3f1f; background: #fbe3cf; }
</style>
