<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Infrastructure\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Src\Inventory\SupplierOrders\Application\UseCases\RecordCalendarFailure;
use Src\Inventory\SupplierOrders\Application\UseCases\SyncOrderCalendar;
use Src\Shared\Domain\Contracts\NegocioContext;
use Src\Shared\Domain\ValueObjects\NegocioId;
use Src\Shared\Infrastructure\Tenancy\FixedNegocioContext;
use Src\Shared\Infrastructure\Tenancy\NegocioTransaction;
use Throwable;

/** Writes an order to a supplier in the Google Calendar of its negocio. */
final class SyncOrderCalendarJob implements ShouldQueue
{
    use Queueable;

    /** Attempts before the order is marked as failed. */
    public int $tries = 5;

    /** @var list<int> seconds to wait before the second, third and later attempts */
    public array $backoff = [10, 60, 300];

    /** Carry the order and its negocio. */
    public function __construct(
        public readonly string $orderId,
        public readonly string $negocioId,
    ) {}

    /** Sync the order inside a transaction of its negocio: a worker has no request to take the negocio from. */
    public function handle(NegocioTransaction $transaction): void
    {
        $this->scope();

        $transaction->run($this->negocioId, fn () => app(SyncOrderCalendar::class)->execute($this->orderId, now()->toDateTimeImmutable()));
    }

    /** The queue gave up: the order keeps the error and shows it as failed. */
    public function failed(?Throwable $exception): void
    {
        $this->scope();

        app(NegocioTransaction::class)->run($this->negocioId, fn () => app(RecordCalendarFailure::class)->execute(
            $this->orderId,
            $exception?->getMessage() ?? 'El trabajo falló sin mensaje.',
            now()->toDateTimeImmutable(),
        ));
    }

    /** Fix the negocio of the job for the use cases. */
    private function scope(): void
    {
        app()->instance(NegocioContext::class, new FixedNegocioContext(new NegocioId($this->negocioId)));
    }
}
