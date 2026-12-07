<script setup lang="ts">
import { computed } from 'vue'

import { formatMoney } from '@/utils/money'

/** A key amount, with the colón symbol a little smaller and lighter than the digits. The text stays "₡4 390". */
const props = defineProps<{ value: number }>()

const parts = computed(() => {
  const text = formatMoney(props.value)
  const at = text.indexOf('₡')
  return at === -1 ? { before: '', symbol: '', rest: text } : { before: text.slice(0, at), symbol: '₡', rest: text.slice(at + 1) }
})
</script>

<template>
  <span class="money-fig">{{ parts.before }}<span v-if="parts.symbol" class="money-sym">{{ parts.symbol }}</span>{{ parts.rest }}</span>
</template>
