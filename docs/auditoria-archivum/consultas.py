"""Cuenta las consultas SQL, el tiempo y el tamaño de cada ruta, una petición a la vez.

Las consultas se cuentan en el registro de PostgreSQL (log_statement=all): se anota dónde termina el
registro antes de la petición y se cuentan las sentencias nuevas cuando termina. Uso:
    python3 consultas.py [etiqueta]
"""
import json, os, re, sys, time, urllib.request, statistics

BASE = "http://127.0.0.1:8100/api/v1"
# Registro de PostgreSQL con log_statement=all. En la demo con Docker se pasa con PG_LOG.
LOG = os.environ.get("PG_LOG", "/tmp/pg18.log")
TIENDA = "archivumparfums"


def call(method, path, token=None, body=None):
    data = json.dumps(body).encode() if body is not None else None
    req = urllib.request.Request(BASE + path, data=data, method=method)
    req.add_header("Accept", "application/json")
    if data is not None:
        req.add_header("Content-Type", "application/json")
    if token:
        req.add_header("Authorization", "Bearer " + token)
    t0 = time.perf_counter()
    try:
        with urllib.request.urlopen(req) as r:
            raw, status = r.read(), r.status
    except urllib.error.HTTPError as e:
        raw, status = e.read(), e.code
    return status, raw, (time.perf_counter() - t0) * 1000


def log_size():
    with open(LOG, "rb") as f:
        f.seek(0, 2)
        return f.tell()


STMT = re.compile(rb"(statement|execute [^:]*): ")


def queries_since(offset):
    time.sleep(float(os.environ.get("PG_LOG_ESPERA", "0.15")))
    with open(LOG, "rb") as f:
        f.seek(offset)
        lines = f.read().splitlines()
    sql = [l for l in lines if STMT.search(l)]
    # BEGIN/COMMIT/SET de la transacción por tienda también son idas a la base: se cuentan aparte.
    control = [l for l in sql if re.search(rb": (BEGIN|COMMIT|ROLLBACK|SELECT set_config|SET |select set_config|DEALLOCATE)", l, re.I)]
    return len(sql), len(control), sql


def login(email):
    s, raw, _ = call("POST", "/sesiones", body={"correo": email, "contrasena": "demo-archivum", "dispositivo": "auditoria"})
    assert s in (200, 201), (s, raw[:200])
    return json.loads(raw)["data"]["token"] if "data" in json.loads(raw) else json.loads(raw)["token"]


def main():
    label = sys.argv[1] if len(sys.argv) > 1 else "demo"
    owner = login("duena@archivumparfums.test")
    customer = login("mariana@clientes.test")
    perfumes = json.loads(call("GET", f"/tiendas/{TIENDA}/perfumes")[1])["data"]
    servicio = json.loads(call("GET", f"/tiendas/{TIENDA}/servicios")[1])["data"][0]["id"]
    perfume = perfumes[0]["id"]
    fecha = time.strftime("%Y-%m-%d", time.localtime(time.time() + 3 * 86400))

    routes = [
        ("Vitrina: perfil de tienda", "GET", f"/tiendas/{TIENDA}", None),
        ("Vitrina: lista de perfumes", "GET", f"/tiendas/{TIENDA}/perfumes", None),
        ("Vitrina: detalle de perfume", "GET", f"/tiendas/{TIENDA}/perfumes/{perfume}", None),
        ("Vitrina: servicios", "GET", f"/tiendas/{TIENDA}/servicios", None),
        ("Vitrina: paquetes", "GET", f"/tiendas/{TIENDA}/paquetes", None),
        ("Vitrina: disponibilidad", "GET", f"/tiendas/{TIENDA}/disponibilidad?servicio={servicio}&fecha={fecha}", None),
        ("Panel: perfumes", "GET", "/panel/perfumes", owner),
        ("Panel: pedidos", "GET", "/panel/pedidos", owner),
        ("Panel: botellas", "GET", "/panel/botellas", owner),
        ("Panel: personal", "GET", "/panel/personal", owner),
        ("Panel: paquetes vendidos", "GET", "/panel/paquetes-vendidos", owner),
        ("Panel: tienda", "GET", "/panel/tienda", owner),
        ("Cliente: mis citas", "GET", "/cuenta/citas", customer),
        ("Cliente: mis pedidos", "GET", "/cuenta/pedidos", customer),
    ]

    rows = []
    for name, method, path, token in routes:
        call(method, path, token)  # calentar
        times, counts = [], None
        for _ in range(5):
            off = log_size()
            status, raw, ms = call(method, path, token)
            n, ctl, sql = queries_since(off)
            times.append(ms)
            counts = (n, ctl)
            size = len(raw)
        items = None
        try:
            body = json.loads(raw)
            if isinstance(body.get("data"), list):
                items = len(body["data"])
        except Exception:
            pass
        rows.append({"ruta": name, "path": path.split("?")[0], "status": status, "consultas": counts[0],
                     "de_control": counts[1], "ms_mediana": round(statistics.median(times), 1),
                     "bytes": size, "elementos": items})
        if "--sql" in sys.argv and name in sys.argv:
            print(b"\n".join(sql).decode(errors="replace"))

    try:
        json.dump(rows, open(f"resultados/consultas-{label}.json", "w"), ensure_ascii=False, indent=1)
    except OSError:
        pass  # en la demo la carpeta del kit es de solo lectura
    print(f"{'ruta':32} {'st':>3} {'cons':>4} {'ctl':>3} {'ms':>7} {'bytes':>7} {'elem':>4}")
    for r in rows:
        print(f"{r['ruta']:32} {r['status']:>3} {r['consultas']:>4} {r['de_control']:>3} {r['ms_mediana']:>7} {r['bytes']:>7} {str(r['elementos']):>4}")
    for t in (owner, customer):
        call("DELETE", "/sesiones/actual", t)


if __name__ == "__main__":
    main()
