import { createRouter, createWebHistory, type RouteLocationRaw } from 'vue-router'

import { useSessionStore } from '@/stores/session'
import type { Ability } from '@/services/types'

declare module 'vue-router' {
  interface RouteMeta {
    public?: boolean
    ability?: Ability
    home?: boolean
  }
}

interface GuardSession {
  isLogged: boolean
  can: (ability: Ability) => boolean
  mustChangePassword?: boolean
}

interface GuardTarget {
  name?: string | symbol | null
  fullPath: string
  meta: { public?: boolean; ability?: Ability; home?: boolean }
}

/** The first page of each kind of account: the platform, the shop of the cliente, the till or the warehouse. */
export function homeFor(session: GuardSession): RouteLocationRaw {
  if (session.mustChangePassword) return { name: 'cambiar-contrasena' }
  if (session.can('plataforma')) return { name: 'plataforma' }
  if (session.can('comprar')) return { name: 'tienda' }
  // A role made by the negocio with only the administration permission starts in the rent and the staff.
  if (!session.can('caja') && !session.can('inventario') && session.can('administrar')) return { name: 'personal' }
  // The bodeguero only has the inventario permission, so the till would be forbidden for them.
  return session.can('caja') ? { name: 'caja' } : { name: 'bodega' }
}

/** Decides where a navigation goes: true to continue, or the redirect. */
export function resolveAccess(to: GuardTarget, session: GuardSession): true | RouteLocationRaw {
  if (to.meta.public) return session.isLogged ? homeFor(session) : true
  if (!session.isLogged) return { name: 'login', query: { redirect: to.fullPath } }
  // The API refuses everything until the temporary password is changed, so nothing else is shown either.
  if (session.mustChangePassword) return to.name === 'cambiar-contrasena' ? true : { name: 'cambiar-contrasena' }
  if (to.name === 'cambiar-contrasena') return homeFor(session)
  // PayPal always comes back to /pago/estado; for the administration that payment was the rent.
  if (to.name === 'pago-estado' && session.can('administrar') && !session.can('comprar')) {
    return { name: 'plan', query: { volver: 'paypal' } }
  }
  if (to.meta.home) return homeFor(session)
  if (to.meta.ability && !session.can(to.meta.ability)) return { name: 'forbidden' }
  return true
}

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes: [
    { path: '/', name: 'home', component: () => import('@/views/ForbiddenView.vue'), meta: { home: true } },
    {
      path: '/login',
      name: 'login',
      component: () => import('@/views/LoginView.vue'),
      meta: { public: true },
    },
    {
      path: '/registro',
      name: 'registro',
      component: () => import('@/views/RegistroView.vue'),
      meta: { public: true },
    },
    {
      path: '/tienda',
      name: 'tienda',
      component: () => import('@/views/TiendaView.vue'),
      meta: { ability: 'comprar' },
    },
    {
      path: '/pago',
      name: 'pago',
      component: () => import('@/views/PagoView.vue'),
      meta: { ability: 'comprar' },
    },
    {
      path: '/pago/estado/:venta?',
      name: 'pago-estado',
      component: () => import('@/views/PagoEstadoView.vue'),
      meta: { ability: 'comprar' },
    },
    {
      path: '/caja',
      name: 'caja',
      component: () => import('@/views/CajaView.vue'),
      meta: { ability: 'caja' },
    },
    {
      path: '/ventas',
      name: 'ventas',
      component: () => import('@/views/VentasView.vue'),
      meta: { ability: 'caja' },
    },
    {
      path: '/fiado',
      name: 'fiado',
      component: () => import('@/views/FiadoView.vue'),
      meta: { ability: 'caja' },
    },
    {
      path: '/saldo',
      name: 'saldo',
      component: () => import('@/views/SaldoView.vue'),
      meta: { ability: 'caja' },
    },
    {
      path: '/bodega',
      name: 'bodega',
      component: () => import('@/views/BodegaView.vue'),
      meta: { ability: 'inventario' },
    },
    {
      path: '/pedidos',
      name: 'pedidos',
      component: () => import('@/views/PedidosView.vue'),
      meta: { ability: 'administrar' },
    },
    {
      path: '/tablero',
      name: 'tablero',
      component: () => import('@/views/TableroView.vue'),
      meta: { ability: 'administrar' },
    },
    {
      path: '/cierre-diario',
      name: 'cierre-diario',
      component: () => import('@/views/CierreDiarioView.vue'),
      meta: { ability: 'administrar' },
    },
    {
      path: '/cambiar-contrasena',
      name: 'cambiar-contrasena',
      component: () => import('@/views/CambiarContrasenaView.vue'),
    },
    {
      path: '/personal',
      name: 'personal',
      component: () => import('@/views/PersonalView.vue'),
      meta: { ability: 'administrar' },
    },
    {
      path: '/plan',
      name: 'plan',
      component: () => import('@/views/PlanView.vue'),
      meta: { ability: 'administrar' },
    },
    {
      path: '/plataforma',
      name: 'plataforma',
      component: () => import('@/views/PlataformaView.vue'),
      meta: { ability: 'plataforma' },
    },
    {
      path: '/sin-permiso',
      name: 'forbidden',
      component: () => import('@/views/ForbiddenView.vue'),
    },
  ],
})

/** The screens already asked for, so a second account on the same page only downloads what is new for it. */
const requested = new Set<unknown>()

/**
 * Once the person is inside, the screens they can open are downloaded in the background, one by one, while the
 * browser is idle. Without this, each screen is fetched the first time it is opened, and that is the pause felt when
 * jumping from one menu item to another.
 */
export function prefetchScreens(session: GuardSession): void {
  if (import.meta.env.MODE === 'test') return
  const loaders = router
    .getRoutes()
    .filter((route) => !route.meta.public && (!route.meta.ability || session.can(route.meta.ability)))
    .map((route) => route.components?.default)
    .filter((component): component is () => Promise<unknown> => typeof component === 'function' && !requested.has(component))
  loaders.forEach((loader) => requested.add(loader))

  const next = (index: number): void => {
    const loader = loaders[index]
    if (!loader) return
    loader()
      .catch(() => undefined)
      .finally(() => schedule(() => next(index + 1)))
  }
  const schedule = (task: () => void): void => {
    if (typeof window.requestIdleCallback === 'function') window.requestIdleCallback(task, { timeout: 1500 })
    else setTimeout(task, 150)
  }
  schedule(() => next(0))
}

router.afterEach((to) => {
  if (to.meta.public) return
  const session = useSessionStore()
  if (session.isLogged && session.user) prefetchScreens(session)
})

router.beforeEach(async (to) => {
  const session = useSessionStore()
  await session.restore()
  return resolveAccess(to, session)
})

export default router
