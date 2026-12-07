<?php

declare(strict_types=1);

namespace Src\Credit\Whatsapp\Infrastructure\Listeners;

use Src\Credit\Customers\Infrastructure\Events\SaldoFiadoActualizado;
use Src\Credit\Whatsapp\Application\UseCases\QueueFiadoNotice;
use Src\Credit\Whatsapp\Infrastructure\Jobs\EnviarWhatsApp;
use Src\Shared\Infrastructure\Tenancy\NegocioTransaction;
use Throwable;

/**
 * What a customer owes changed (a sale on fiado, an abono, a cancellation): the notice is queued. Whatever fails here is
 * reported and swallowed, because the sale or the abono is already saved and must not answer with an error.
 */
final readonly class SendFiadoNoticeByWhatsapp
{
    /** Queue the notice when WhatsApp is on for the negocio of the customer. */
    public function handle(SaldoFiadoActualizado $event): void
    {
        $configured = config('services.whatsapp.negocio_id');

        if (! is_string($configured) || $configured === '' || $configured !== $event->negocioId) {
            return;
        }

        try {
            $queued = app(NegocioTransaction::class)->run($event->negocioId, fn () => app(QueueFiadoNotice::class)->execute(
                $event->negocioId,
                $event->customerId,
                $event->balance,
            ));

            if ($queued !== null) {
                EnviarWhatsApp::dispatch($queued->messageId, $event->negocioId, $queued->notice);
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
