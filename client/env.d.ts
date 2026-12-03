/// <reference types="vite/client" />

interface ImportMetaEnv {
  /** Id of the negocio where new clientes register when the link has no ?negocio=. */
  readonly VITE_NEGOCIO_ID?: string
  /** Public key of the Reverb app; without it the live board works without updates in real time. */
  readonly VITE_REVERB_APP_KEY?: string
  /** Where the browser reaches Reverb: localhost:8080 over http in development, the domain on 443 over https in production. */
  readonly VITE_REVERB_HOST?: string
  readonly VITE_REVERB_PORT?: string
  readonly VITE_REVERB_SCHEME?: string
}
