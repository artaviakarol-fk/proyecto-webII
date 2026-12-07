<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Application\UseCases;

use DateTimeImmutable;
use Src\Inventory\SupplierOrders\Application\Contracts\Reminders;
use Src\Shared\Domain\Contracts\NegocioContext;
use Src\Shared\Domain\Contracts\TransactionRunner;

/** A delivery of a reminder failed: the attempt and its error are recorded, and the last one marks it as failed. */
final readonly class RecordReminderFailure
{
    /** Longest error kept. */
    public const int MAX_ERROR = 500;

    /** Receive the ports of the negocio, the transaction and the reminders. */
    public function __construct(
        private NegocioContext $context,
        private TransactionRunner $transaction,
        private Reminders $reminders,
    ) {}

    /** Record the failure; with $final the queue gave up retrying. */
    public function execute(string $reminderId, string $error, bool $final, DateTimeImmutable $now): void
    {
        $negocioId = $this->context->current();

        $this->transaction->run(fn () => $this->reminders->recordFailure($negocioId, $reminderId, mb_substr($error, 0, self::MAX_ERROR), $final, $now));
    }
}
