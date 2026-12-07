<?php

declare(strict_types=1);

namespace Src\Shared\Infrastructure\Http\Resources;

use DateTimeInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Src\Shared\Application\DTOs\OperationsReport;

/**
 * @property-read OperationsReport $resource
 */
final class OperationsPanelResource extends JsonResource
{
    /** Wrap the report. */
    public function __construct(private readonly OperationsReport $report)
    {
        parent::__construct($report);
    }

    /**
     * How the system is doing: `estado` is `ok` or `degraded`; `cola.estado` is `ok`, `delayed` (the oldest job has
     * waited more than five minutes) or `unavailable`; the errors are the latest failed jobs, newest first, with
     * only the first line of the message.
     *
     * @return array{estado: string, base_de_datos: string, cola: array{estado: string, pendientes: int, fallidas: int, espera_mas_antigua_s: int}, errores_recientes: list<array{id: string, trabajo: string, cola: string, fallo_en: string, mensaje: string}>, revisado_en: string}
     */
    public function toArray(Request $request): array
    {
        $health = $this->report->health;

        return [
            'estado' => $health->isHealthy() ? 'ok' : 'degraded',
            'base_de_datos' => $health->databaseAvailable ? 'ok' : 'unavailable',
            'cola' => [
                'estado' => $health->queueStatus(),
                'pendientes' => $health->queue->pending ?? 0,
                'fallidas' => $health->queue->failed ?? 0,
                'espera_mas_antigua_s' => $health->queue->oldestPendingSeconds ?? 0,
            ],
            'errores_recientes' => $this->failures(),
            'revisado_en' => $health->checkedAt->format(DateTimeInterface::ATOM),
        ];
    }

    /**
     * The latest failed jobs.
     *
     * @return list<array{id: string, trabajo: string, cola: string, fallo_en: string, mensaje: string}>
     */
    private function failures(): array
    {
        $failures = [];
        foreach ($this->report->failures as $failure) {
            $failures[] = [
                'id' => $failure->id,
                'trabajo' => $failure->job,
                'cola' => $failure->queue,
                'fallo_en' => $failure->failedAt->format(DateTimeInterface::ATOM),
                'mensaje' => $failure->message,
            ];
        }

        return $failures;
    }
}
