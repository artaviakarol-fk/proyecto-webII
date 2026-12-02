<?php
// Mide el tamaño del prompt del recomendador con el catálogo de la copia local (no llama a ningún proveedor).
use Src\Shared\Domain\ValueObjects\BusinessId;
$ctx = new class implements \Src\Shared\Domain\Contracts\BusinessContext {
    public function current(): BusinessId { return new BusinessId('0192f0c4-0000-7000-8000-000000000001'); }
};
app()->instance(\Src\Shared\Domain\Contracts\BusinessContext::class, $ctx);
$catalog = app(\Src\Recommendations\Recommender\Infrastructure\Catalog\ShowcaseRecommendableCatalog::class)->perfumes();
// Con CANDIDATOS=40 simula la recomendación del informe: enviar al modelo solo 40 perfumes ya filtrados.
$limite = (int) getenv('CANDIDATOS');
if ($limite > 0) {
    $catalog = is_array($catalog) ? array_slice($catalog, 0, $limite) : $catalog->take($limite);
}
$text = (new \Src\Recommendations\Recommender\Infrastructure\Ai\RecommendationAgent($catalog))->instructions();
printf("perfumes=%d caracteres=%d tokens_aprox=%d\n", count($catalog), mb_strlen($text), intdiv(mb_strlen($text), 4));
