<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router'

import AccessibilityMenu from '@/components/AccessibilityMenu.vue'
import BrandLogo from '@/components/BrandLogo.vue'
import CartIcon from '@/components/CartIcon.vue'
import ReminderBell from '@/components/ReminderBell.vue'
import ReservationsDrawer from '@/components/ReservationsDrawer.vue'
import { useReservationsStore } from '@/stores/reservations'
import { useSessionStore } from '@/stores/session'
import { useSubscriptionStore } from '@/stores/subscription'
import { SERVICE_STATUS } from '@/utils/subscription'

const session = useSessionStore()
const reservations = useReservationsStore()
const subscription = useSubscriptionStore()
const router = useRouter()
const route = useRoute()

// The sections of the menu, in order, for the permissions of the account.
const links = computed(() =>
  (
    [
      ['plataforma', 'plataforma', 'Negocios', ['M3 21h18', 'M5 21V8l7-5 7 5v13', 'M9 21v-6h6v6']],
      ['comprar', 'tienda', 'Tienda', ['M4 9h16l-1 11H5z', 'M9 9V7a3 3 0 0 1 6 0v2']],
      ['caja', 'caja', 'Caja', ['M4 10h16v10H4z', 'M7 10V5h10v5', 'M8 14h2M14 14h2M8 17h8']],
      ['caja', 'ventas', 'Ventas', ['M6 3h12v18l-3-2-3 2-3-2-3 2z', 'M9 8h6M9 12h6']],
      ['caja', 'fiado', 'Fiado', ['M6 3h9l3 3v15H6z', 'M9 10h6M9 14h6M9 18h3']],
      ['caja', 'saldo', 'Saldo', ['M4 7h14a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H4z', 'M4 7l11-3v3', 'M16 13h1']],
      ['inventario', 'bodega', 'Bodega', ['M3 8l9-5 9 5v12H3z', 'M7 20v-7h10v7', 'M7 16h10']],
      ['administrar', 'tablero', 'Tablero', ['M4 20V10', 'M10 20V4', 'M16 20v-7', 'M22 20H2']],
      ['administrar', 'pedidos', 'Pedidos', ['M1 6h13v10H1z', 'M14 9h4l3 3v4h-7', 'M5 19a2 2 0 1 0 0-.1M17 19a2 2 0 1 0 0-.1']],
      ['administrar', 'cierre-diario', 'Cierre diario', ['M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18z', 'M12 7v5l3 2']],
      ['administrar', 'personal', 'Personal', ['M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8z', 'M2 21a7 7 0 0 1 14 0', 'M16 3.5a4 4 0 0 1 0 7.5M22 21a7 7 0 0 0-4-6.3']],
      ['administrar', 'plan', 'Plan', ['M3 6h18v12H3z', 'M3 10h18', 'M7 15h4']],
    ] as const
  )
    .filter(([ability]) => session.can(ability))
    .map(([, name, label, icon]) => ({ name, label, icon })),
)
// The staff gets the menu as a column on the left; the cliente, with only the shop, keeps it in the header.
const sideMenu = computed(() => links.value.length > 2)
// The header appears once the account is known and the page is not the login or the registration, so logging in
// goes straight from the login screen to the protected page without showing the login inside the header.
const showChrome = computed(
  () => session.user !== null && !session.mustChangePassword && route.meta.public !== true,
)
const warning = computed(() => {
  const plan = subscription.current
  return plan?.aviso ? { text: plan.aviso, tone: SERVICE_STATUS[plan.estado].tone } : null
})

// The warning of the rent can be closed for the rest of the day; it comes back tomorrow, or if it changes.
const DISMISS_KEY = 'minisuper.planbar'
const dismissedFor = ref(readDismissed())
const warningKey = computed(() => (warning.value ? `${new Date().toDateString()}|${warning.value.text}` : ''))
const showWarning = computed(() => warning.value !== null && dismissedFor.value !== warningKey.value)
function readDismissed(): string {
  try {
    return localStorage.getItem(DISMISS_KEY) ?? ''
  } catch {
    return ''
  }
}
function dismissWarning() {
  dismissedFor.value = warningKey.value
  try {
    localStorage.setItem(DISMISS_KEY, warningKey.value)
  } catch {
    /* storage unavailable: closed until the page is reloaded */
  }
}

// The administration sees the warning of the rent on every page while it is close to the date or past it.
watch(
  () => [session.user?.id, session.mustChangePassword] as const,
  ([id, mustChange]) => {
    if (id && !mustChange && session.can('administrar')) {
      // Suspended: the administration can only see and pay, so it starts in the plan.
      void subscription.load().then(() => {
        if (subscription.current?.estado === 'suspendido') void router.push({ name: 'plan' })
      })
    } else subscription.clear()
  },
  { immediate: true },
)

// The cliente keeps the reservas of the side cart up to date as soon as the session is known.
watch(
  () => session.user?.id,
  (id) => {
    if (id && session.can('comprar')) void reservations.load()
  },
  { immediate: true },
)

async function salir() {
  await session.logout()
  reservations.clear()
  subscription.clear()
  await router.push({ name: 'login' })
}
</script>

<template>
  <header v-if="showChrome" class="site-header" :class="{ 'with-side': sideMenu }">
    <div class="header-inner">
      <BrandLogo :size="34" />
      <nav v-if="!sideMenu" class="nav-list" aria-label="Secciones">
        <RouterLink v-for="link in links" :key="link.name" class="nav-link" :to="{ name: link.name }">{{ link.label }}</RouterLink>
      </nav>
      <div class="hright">
        <AccessibilityMenu in-header />
        <ReminderBell v-if="session.can('administrar')" />
        <button
          v-if="session.can('comprar')"
          class="cartbtn"
          type="button"
          :aria-label="`Mi compra: ${reservations.count} ${reservations.count === 1 ? 'producto' : 'productos'}`"
          @click="reservations.drawerOpen = true"
        >
          <CartIcon />
          <span v-if="reservations.count > 0" class="badge">{{ reservations.count }}</span>
        </button>
        <div>
          <b>{{ session.user?.nombre }}</b>
          <small>{{ session.user?.rol_nombre ?? session.user?.rol }}</small>
        </div>
        <button class="hbtn" type="button" @click="salir">Salir</button>
      </div>
    </div>
  </header>
  <div class="app-body" :class="{ 'with-side': showChrome && sideMenu }">
    <nav v-if="showChrome && sideMenu" class="side-nav" aria-label="Secciones">
      <RouterLink v-for="link in links" :key="link.name" class="nav-link" :to="{ name: link.name }" :title="link.label">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path v-for="d in link.icon" :key="d" :d="d" />
        </svg>
        <span>{{ link.label }}</span>
      </RouterLink>
    </nav>
    <div class="app-content">
      <div v-if="showChrome && warning && showWarning && $route.name !== 'plan'" class="planbar" :class="warning.tone" role="status">
        <div>
          <span>{{ warning.text }}</span>
          <RouterLink :to="{ name: 'plan' }">Ver plan y pagar</RouterLink>
          <button class="planbar-close" type="button" aria-label="Cerrar el aviso por hoy" title="Cerrar por hoy" @click="dismissWarning">×</button>
        </div>
      </div>
      <main :class="{ page: showChrome }"><RouterView /></main>
    </div>
  </div>
  <footer v-if="showChrome" class="site-footer">
    <b>TuMiniSúper</b> · Minisúper Teresita · Sistema de caja, inventario, fiado y pedidos en línea
  </footer>
  <ReservationsDrawer v-if="session.can('comprar')" />
  <AccessibilityMenu v-if="!showChrome" />
</template>
