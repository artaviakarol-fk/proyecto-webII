Auditoría de la Investigación 2, pista 3 (Rendimiento y costo), sobre `v-avance2` (`dd2f31c2`).

**Dónde**

`POST /api/v1/tiendas/{tienda}/recomendaciones`:
- `ShowcaseRecommendableCatalog::perfumes()` lee todos los perfumes visibles, sin límite.
- `RecommendationAgent::instructions()` los pone en JSON dentro del prompt.

**Cómo reproducirlo** (sin llamar al proveedor)

1. Tener 200 perfumes visibles en la copia local.
2. Armar el prompt igual que el agente y medirlo, con `medir-prompt.php` del repo del equipo auditor.

**Resultado**

`perfumes=200 caracteres=81670 tokens_aprox=20417`. Cada perfume agrega unos 100 tokens.

**Impacto**

Con `gemini-3.5-flash-lite` (US$0,30 por millón de tokens de entrada y US$2,50 por millón de salida), cada recomendación cuesta cerca de US$0,007: unos **US$7 por cada mil recomendaciones**. Eso equivale a unas 200.000 peticiones normales al VPS.

En la capa gratuita, un prompt grande agota la cuota antes. Cuando eso pasa, se usa el recomendador por reglas (R50) en lugar de la IA.

**Recomendación**

- Filtrar candidatos antes de llamar al modelo, por notas, familia o presupuesto, con un máximo de unos 40.
- Enviar solo los campos que el modelo usa.
- Registrar en el log los tokens de cada respuesta.

---
Informe completo de la auditoría (equipo Minisúper Teresita): https://github.com/artaviakarol-fk/proyecto-webII/blob/develop/docs/auditoria-equipo-archivum.md
