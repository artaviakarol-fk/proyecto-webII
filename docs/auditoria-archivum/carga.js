// Prueba de carga de la auditoría (pista 3) sobre la COPIA LOCAL de ArchivumParfums v-avance2.
// Nunca se ejecuta contra el despliegue del equipo. Uso:
//   k6 run -e VUS=10 -e DURACION=60s carga.js
import http from 'k6/http';
import { check, sleep } from 'k6';

const BASE = __ENV.BASE || 'http://127.0.0.1:8100/api/v1';
const TIENDA = 'archivumparfums';
const H = { headers: { Accept: 'application/json' } };

export const options = {
  scenarios: {
    vitrina: { executor: 'constant-vus', vus: Number(__ENV.VUS || 10), duration: __ENV.DURACION || '60s', exec: 'vitrina' },
    panel: { executor: 'constant-vus', vus: Math.max(1, Math.round(Number(__ENV.VUS || 10) / 5)), duration: __ENV.DURACION || '60s', exec: 'panel' },
  },
  summaryTrendStats: ['avg', 'med', 'p(90)', 'p(95)', 'p(99)', 'max'],
  // Un umbral por ruta hace que k6 muestre el p95 de cada una por separado.
  thresholds: Object.assign({ http_req_failed: ['rate<0.01'] }, ...['vitrina perfumes', 'vitrina detalle', 'vitrina servicios',
    'vitrina disponibilidad', 'panel pedidos', 'panel perfumes', 'panel botellas'].map((n) => ({ [`http_req_duration{name:${n}}`]: ['p(95)<500'] }))),
};

export function setup() {
  const login = http.post(`${BASE}/sesiones`, JSON.stringify({ correo: 'duena@archivumparfums.test', contrasena: 'demo-archivum', dispositivo: 'k6' }),
    { headers: { 'Content-Type': 'application/json', Accept: 'application/json' } });
  const token = login.json('data.token') || login.json('token');
  const perfumes = http.get(`${BASE}/tiendas/${TIENDA}/perfumes`, H).json('data').map((p) => p.id);
  const servicio = http.get(`${BASE}/tiendas/${TIENDA}/servicios`, H).json('data.0.id');
  return { token, perfumes, servicio };
}

// Una persona clienta navegando la vitrina: lista, una página más, un detalle y la disponibilidad.
export function vitrina(d) {
  const tag = (name) => ({ headers: H.headers, tags: { name } });
  const pagina = 1 + Math.floor(Math.random() * 10);
  check(http.get(`${BASE}/tiendas/${TIENDA}/perfumes?pagina=${pagina}`, tag('vitrina perfumes')), { 'perfumes 200': (r) => r.status === 200 });
  const perfume = d.perfumes[Math.floor(Math.random() * d.perfumes.length)];
  check(http.get(`${BASE}/tiendas/${TIENDA}/perfumes/${perfume}`, tag('vitrina detalle')), { 'detalle 200': (r) => r.status === 200 });
  check(http.get(`${BASE}/tiendas/${TIENDA}/servicios`, tag('vitrina servicios')), { 'servicios 200': (r) => r.status === 200 });
  const fecha = new Date(Date.now() + 86400000 * (1 + Math.floor(Math.random() * 14))).toISOString().slice(0, 10);
  check(http.get(`${BASE}/tiendas/${TIENDA}/disponibilidad?servicio=${d.servicio}&fecha=${fecha}`, tag('vitrina disponibilidad')), { 'disp 200': (r) => r.status === 200 });
  sleep(1);
}

// La dueña trabajando en el panel: pedidos, perfumes y botellas.
export function panel(d) {
  const p = { headers: { Accept: 'application/json', Authorization: `Bearer ${d.token}` } };
  check(http.get(`${BASE}/panel/pedidos`, Object.assign({ tags: { name: 'panel pedidos' } }, p)), { 'pedidos 200': (r) => r.status === 200 });
  check(http.get(`${BASE}/panel/perfumes`, Object.assign({ tags: { name: 'panel perfumes' } }, p)), { 'perfumes 200': (r) => r.status === 200 });
  check(http.get(`${BASE}/panel/botellas`, Object.assign({ tags: { name: 'panel botellas' } }, p)), { 'botellas 200': (r) => r.status === 200 });
  sleep(2);
}

export function teardown(d) {
  http.del(`${BASE}/sesiones/actual`, null, { headers: { Accept: 'application/json', Authorization: `Bearer ${d.token}` } });
}
