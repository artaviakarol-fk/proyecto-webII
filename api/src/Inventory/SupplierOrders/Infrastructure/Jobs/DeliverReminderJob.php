<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Infrastructure\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Src\Inventory\SupplierOrders\Application\UseCases\DeliverReminder;
use Src\Inventory\SupplierOrders\Application\UseCases\RecordReminderFailure;
use Src\Shared\Domain\Contracts\NegocioContext;
use Src\Shared\Domain\ValueObjects\NegocioId;
use Src\Shared\Infrastructure\Tenancy\FixedNegocioContext;
use Src\Shared\Infrastructure\Tenancy\NegocioTransaction;
use Throwable;

/** Runs at the moment of a reminder of an order to a supplier. */
final class DeliverReminderJob implements ShouldQueue
{
    use Queueable;

    /** Attempts before the job is recorded as failed. */
    public int $tries = 5;

    /** @var list<int> seconds to wait before the second, third and later attempts */
    public array $backoff = [10, 60, 300];

    /** Carry the reminder and its negocio. */
    public function __construct(
        public readonly string $reminderId,
        public readonly string $negocioId,
    ) {}

    /** Deliver the reminder inside a transaction of its negocio: a worker has no request to take the negocio from. */
    public function handle(NegocioTransaction $transaction): void
    {
        $this->scope();

        $transaction->run($this->negocioId, fn (): string => app(DeliverReminder::class)->execute($this->reminderId, now()->toDateTimeImmutable()));
    }

    /** The queue gave up: the reminder keeps the error and is marked as failed, so the failure is not silent. */
    public function failed(?Throwable $exception): void
    {
        $this->scope();

        app(NegocioTransaction::class)->run($this->negocioId, fn () => app(RecordReminderFailure::class)->execute(
            $this->reminderId,
            $exception?->getMessage() ?? 'El trabajo falló sin mensaje.',
            true,
            now()->toDateTimeImmutable(),
        ));
    }

    /** Fix the negocio of the job for the use cases. */
    private function scope(): void
    {
        app()->instance(NegocioContext::class, new FixedNegocioContext(new NegocioId($this->negocioId)));
    }
}
