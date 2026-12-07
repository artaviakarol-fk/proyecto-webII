<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Infrastructure\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Src\Inventory\Reservations\Application\UseCases\ExpireOverdueReservations;
use Src\Inventory\SupplierOrders\Application\UseCases\DeliverDueReminders;
use Src\Inventory\SupplierOrders\Application\UseCases\RequeueStalledCalendarSyncs;
use Src\Shared\Domain\Contracts\NegocioContext;
use Src\Shared\Domain\ValueObjects\NegocioId;
use Src\Shared\Infrastructure\Tenancy\FixedNegocioContext;
use Src\Shared\Infrastructure\Tenancy\NegocioTransaction;

/**
 * Safety net that the scheduler runs every five minutes: if the worker was down when a reminder or the end of a reserva
 * was due, this delivers the reminder and expires the reserva, and queues again the orders that never reached the
 * Google Calendar. Each negocio is handled in its own transaction, so Row Level Security keeps applying.
 */
final class SweepQueueBacklogCommand extends Command
{
    /** @var string */
    protected $signature = 'cola:revisar-pendientes';

    /** @var string */
    protected $description = 'Entrega los recordatorios atrasados y vence las reservas cuyo tiempo terminó, por si el worker estuvo detenido.';

    /** Go through every negocio. */
    public function handle(NegocioTransaction $transaction): int
    {
        $now = now()->toDateTimeImmutable();
        $sent = 0;
        $expired = 0;
        $calendar = 0;

        foreach (DB::table('negocios')->orderBy('id')->pluck('id') as $negocioId) {
            app()->instance(NegocioContext::class, new FixedNegocioContext(new NegocioId((string) $negocioId)));

            $transaction->run((string) $negocioId, function () use (&$sent, &$expired, &$calendar, $now): void {
                $sent += app(DeliverDueReminders::class)->execute($now);
                $expired += app(ExpireOverdueReservations::class)->execute($now);
                $calendar += app(RequeueStalledCalendarSyncs::class)->execute($now);
            });
        }

        $this->info("Recordatorios entregados: {$sent}. Reservas vencidas: {$expired}. Pedidos reenviados al calendario: {$calendar}.");

        return self::SUCCESS;
    }
}
