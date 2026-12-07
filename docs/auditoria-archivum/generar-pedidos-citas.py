"""Crea por la API pedidos y citas ficticios en la copia local, para medir las rutas que los listan."""
import json, sys, time, datetime
sys.path.insert(0, ".")
from consultas import call, login, TIENDA

clientes = ["mariana@clientes.test", "carlos@clientes.test", "sofia@clientes.test"]
tokens = [login(c) for c in clientes]

perfumes = []
for pagina in range(1, 4):
    perfumes += json.loads(call("GET", f"/tiendas/{TIENDA}/perfumes?pagina={pagina}")[1])["data"]
presentaciones = [p["id"] for perf in perfumes for p in perf["presentaciones"]]
print("presentaciones disponibles:", len(presentaciones), "ejemplo:", json.dumps(perfumes[0]["presentaciones"][0])[:200])

creados, errores = 0, {}
for i in range(45):
    lineas = [{"presentacion_id": presentaciones[(i * 7 + k * 13) % len(presentaciones)], "cantidad": 1} for k in range(4)]
    s, raw, _ = call("POST", f"/tiendas/{TIENDA}/pedidos", tokens[i % 3], {"lineas": lineas})
    if s in (200, 201):
        creados += 1
    else:
        errores[s] = raw[:300]
    time.sleep(0.05)
print("pedidos creados:", creados, "errores:", errores)

servicio = json.loads(call("GET", f"/tiendas/{TIENDA}/servicios")[1])["data"][0]["id"]
citas = 0
for d in range(1, 21):
    fecha = (datetime.date.today() + datetime.timedelta(days=d)).isoformat()
    s, raw, _ = call("GET", f"/tiendas/{TIENDA}/disponibilidad?servicio={servicio}&fecha={fecha}")
    huecos = json.loads(raw).get("data", [])
    if d == 1:
        print("disponibilidad ejemplo:", fecha, raw[:300])
    for h in huecos[:2]:
        inicio = h.get("inicia_en") or h.get("inicio") or h
        s, raw, _ = call("POST", f"/tiendas/{TIENDA}/citas", tokens[citas % 3], {"servicio_id": servicio, "inicia_en": inicio})
        if s in (200, 201):
            citas += 1
        else:
            print("cita", s, raw[:200]); break
print("citas creadas:", citas)
for t in tokens:
    call("DELETE", "/sesiones/actual", t)
