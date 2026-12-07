import Echo from 'laravel-echo'
import Pusher from 'pusher-js'

import { tokenStorage } from './http'
import { formatMoney } from '@/utils/money'

/** The events the API publishes on the private channel of the negocio. */
export const LIVE_EVENTS = [
  'venta.cobrada',
  'venta.anulada',
  'stock.actualizado',
  'reserva.creada',
  'reserva.cancelada',
  'fiado.actualizado',
] as const

export type LiveEventName = (typeof LIVE_EVENTS)[number]
export type LivePayload = Record<string, unknown>
export type ConnectionState = 'conectando' | 'en-vivo' | 'sin-conexion' | 'apagado'

export interface LiveConnection {
  stop: () => void
}

const METHODS: Record<string, string> = {
  efectivo: 'efectivo',
  tarjeta: 'tarjeta',
  sinpe_movil: 'SINPE Móvil',
  fiado: 'fiado',
  saldo: 'saldo prepagado',
}

/** One line of the activity feed for an event; null for the ones that only refresh the numbers. */
export function describeEvent(name: LiveEventName, payload: LivePayload): string | null {
  const total = typeof payload.total === 'number' ? formatMoney(payload.total) : ''
  switch (name) {
    case 'venta.cobrada':
      return `Venta cobrada por ${total} (${METHODS[String(payload.metodo_pago)] ?? String(payload.metodo_pago)})`
    case 'venta.anulada':
      return `Venta anulada por ${total}`
    case 'reserva.creada':
      return `Nueva reserva de ${String(payload.cantidad)} unidad${payload.cantidad === 1 ? '' : 'es'} desde la tienda`
    case 'reserva.cancelada':
      return 'Una reserva se canceló'
    case 'fiado.actualizado':
      return `Un fiado quedó en ${typeof payload.saldo === 'number' ? formatMoney(payload.saldo) : ''}`
    default:
      return null
  }
}

/** True when the client knows where Reverb is; without the key the board still works, only without live updates. */
export function realtimeConfigured(): boolean {
  return Boolean(import.meta.env.VITE_REVERB_APP_KEY)
}

/**
 * Listen to the private channel `negocio.{id}` through Reverb. The API signs the subscription with the same token
 * of the session, so only the staff of that negocio can listen.
 */
export function listenToNegocio(
  negocioId: string,
  onEvent: (name: LiveEventName, payload: LivePayload) => void,
  onState: (state: ConnectionState) => void,
): LiveConnection {
  if (!realtimeConfigured()) {
    onState('apagado')
    return { stop: () => {} }
  }

  const scheme = import.meta.env.VITE_REVERB_SCHEME ?? 'http'
  const port = Number(import.meta.env.VITE_REVERB_PORT ?? (scheme === 'https' ? 443 : 8080))
  const echo = new Echo({
    broadcaster: 'reverb',
    Pusher,
    key: import.meta.env.VITE_REVERB_APP_KEY,
    wsHost: import.meta.env.VITE_REVERB_HOST ?? window.location.hostname,
    wsPort: port,
    wssPort: port,
    forceTLS: scheme === 'https',
    enabledTransports: ['ws', 'wss'],
    authEndpoint: '/api/v1/broadcasting/auth',
    auth: { headers: { Authorization: `Bearer ${tokenStorage.get() ?? ''}`, Accept: 'application/json' } },
  })

  onState('conectando')
  const pusher = echo.connector.pusher as Pusher
  pusher.connection.bind('connected', () => onState('en-vivo'))
  pusher.connection.bind('unavailable', () => onState('sin-conexion'))
  pusher.connection.bind('failed', () => onState('sin-conexion'))

  const channel = echo.private(`negocio.${negocioId}`)
  channel.error(() => onState('sin-conexion'))
  for (const name of LIVE_EVENTS) {
    // broadcastAs() names the event, so Echo needs the leading dot to take it as is.
    channel.listen(`.${name}`, (payload: LivePayload) => onEvent(name, payload))
  }

  return {
    stop: () => {
      echo.leave(`negocio.${negocioId}`)
      echo.disconnect()
    },
  }
}
