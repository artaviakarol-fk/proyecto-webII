"""Busca N+1: pide la misma lista con 5, 20 y 100 elementos por página y cuenta las consultas SQL de cada petición.

Si las consultas no cambian con el tamaño de la página, las relaciones se cargan en lote y no hay N+1. Uso:
    PG_LOG=<registro de PostgreSQL> python3 n-mas-1.py
"""
import json, sys
sys.path.insert(0, "/kit")
from consultas import TIENDA, call, log_size, login, queries_since

owner = login("duena@archivumparfums.test")
listas = [
    ("Vitrina: perfumes", f"/tiendas/{TIENDA}/perfumes", None),
    ("Panel: perfumes", "/panel/perfumes", owner),
    ("Panel: botellas", "/panel/botellas", owner),
]
print(f"{'lista':20} {'por página':>10} {'elementos':>9} {'consultas':>9}")
for nombre, ruta, token in listas:
    for tam in (5, 20, 100):
        path = f"{ruta}?por_pagina={tam}"
        call("GET", path, token)  # calentar
        inicio = log_size()
        status, raw, _ = call("GET", path, token)
        consultas, _, _ = queries_since(inicio)
        elementos = len(json.loads(raw)["data"])
        print(f"{nombre:20} {tam:>10} {elementos:>9} {consultas:>9}")
call("DELETE", "/sesiones/actual", owner)
