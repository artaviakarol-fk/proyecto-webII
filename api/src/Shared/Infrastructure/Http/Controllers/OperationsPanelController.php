<?php

declare(strict_types=1);

namespace Src\Shared\Infrastructure\Http\Controllers;

use Src\Shared\Application\UseCases\GetOperationsPanel;
use Src\Shared\Infrastructure\Http\Resources\OperationsPanelResource;

final readonly class OperationsPanelController
{
    /**
     * Panel de operación de la plataforma: la salud del sistema, el estado de la cola y los últimos trabajos que
     * fallaron. Solo para el superadmin.
     */
    public function __invoke(GetOperationsPanel $panel): OperationsPanelResource
    {
        return new OperationsPanelResource($panel->execute(now()->toDateTimeImmutable()));
    }
}
