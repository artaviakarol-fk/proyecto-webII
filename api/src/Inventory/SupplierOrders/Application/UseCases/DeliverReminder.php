<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Application\UseCases;

use DateTimeImmutable;
use Src\Inventory\SupplierOrders\Application\Contracts\ReminderQueue;
use Src\Inventory\SupplierOrders\Application\Contracts\Reminders;
use Src\Inventory\SupplierOrders\Domain\ValueObjects\SupplierOrderStatus;
use Src\Shared\Domain\Contracts\NegocioContext;
use Src\Shared\Domain\Contracts\TransactionRunner;

/** The moment of a reminder came: the administration sees it in the app, unless its order was closed. */
final readonly class DeliverReminder
{
    /** Receive the ports of the negocio, the transaction, the reminders and the queue. */
    public function __construct(
        private NegocioContext $context,
        private TransactionRunner $transaction,
        private Reminders $reminders,
        private ReminderQueue $queue,
    ) {}

    /**
     * Deliver the reminder once. It runs again harmlessly: one that already went out, was discarded or failed is left
     * as it is, and one whose moment has not come yet (a clock a little ahead) goes back to the queue. Answer the
     * new status.
     */
    public function execute(string $reminderId, DateTimeImmutable $now): string
    {
        $negocioId = $this->context->current();

        return $this->transaction->run(function () use ($negocioId, $reminderId, $now): string {
            $reminder = $this->reminders->lock($negocioId, $reminderId);

            if ($reminder === null || $reminder['status'] !== 'programado') {
                return $reminder['status'] ?? 'no_encontrado';
            }

            if ($reminder['at'] > $now) {
                $this->queue->deliverAt($negocioId, $reminderId, $reminder['at']);

                return 'programado';
            }

            if ($reminder['order_status'] !== SupplierOrderStatus::Scheduled->value) {
                $this->reminders->markDiscarded($negocioId, $reminderId, $now);

                return 'descartado';
            }

            $this->reminders->markSent($negocioId, $reminderId, $now);

            return 'enviado';
        });
    }
}
