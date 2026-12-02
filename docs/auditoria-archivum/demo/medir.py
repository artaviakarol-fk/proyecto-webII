"""Pide la lista de pedidos del panel como la dueña de la tienda demo y muestra el tiempo de cada respuesta."""
import json, sys
sys.path.insert(0, "/kit")
from consultas import call, login

token = login("duena@archivumparfums.test")
call("GET", "/panel/pedidos", token)  # la primera petición calienta la caché; no se cuenta
for intento in (1, 2, 3):
    status, raw, ms = call("GET", "/panel/pedidos", token)
    datos = json.loads(raw)
    print(f"  Intento {intento}: {ms:6.0f} ms  |  HTTP {status}  |  pedidos en la respuesta: {len(datos['data'])}"
          f"  |  pedidos en la tienda: {datos['meta']['total']}")
call("DELETE", "/sesiones/actual", token)
