<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'

import { catalogPhoto } from '@/services/api'

const props = defineProps<{ productId: string; alt: string }>()

const src = ref<string | null>(null)
const box = ref<HTMLElement | null>(null)

// An <img> cannot send the token, so the photo is downloaded with it and shown from a local URL.
// The URLs are kept by product, so going back to the shop shows the photos at once, without downloading them again.
const known = new Map<string, string>()
const pending = new Map<string, Promise<string>>()

function load(id: string): Promise<string> {
  const ready = known.get(id)
  if (ready) return Promise.resolve(ready)
  let request = pending.get(id)
  if (!request) {
    request = catalogPhoto(id)
      .then((blob) => {
        const url = URL.createObjectURL(blob)
        known.set(id, url)
        return url
      })
      .finally(() => pending.delete(id))
    pending.set(id, request)
  }
  return request
}

async function show() {
  try {
    src.value = await load(props.productId)
  } catch {
    src.value = null
  }
}

let observer: IntersectionObserver | null = null

// Only the photos that are about to be seen are downloaded (200 px before they enter the screen), not the whole catalog.
onMounted(() => {
  if (known.has(props.productId) || typeof IntersectionObserver === 'undefined' || !box.value) {
    void show()
    return
  }
  observer = new IntersectionObserver(
    (entries) => {
      if (entries.some((e) => e.isIntersecting)) {
        observer?.disconnect()
        void show()
      }
    },
    { rootMargin: '200px' },
  )
  observer.observe(box.value)
})
onBeforeUnmount(() => observer?.disconnect())
</script>

<template>
  <span ref="box" class="auth-image">
    <img v-if="src" :src="src" :alt="alt" decoding="async" />
    <span v-else class="placeholder" aria-hidden="true">🛒</span>
  </span>
</template>

<style scoped>
.auth-image { display: grid; place-items: center; width: 100%; height: 100%; min-height: 0; }
.placeholder { font-size: 2.2rem; }
</style>
