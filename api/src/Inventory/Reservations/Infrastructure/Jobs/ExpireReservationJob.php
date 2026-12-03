<?php

declare(strict_types=1);

namespace Src\Inventory\Reservations\Infrastructure\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Src\Inventory\Reservations\Application\UseCases\ExpireReservation;
use Src\Shared\Domain\Contracts\NegocioContext;
use Src\Shared\Domain\ValueObjects\NegocioId;
use Src\Shared\Infrastructure\Tenancy\FixedNegocioContext;
use Src\Shared\Infrastructure\Tenancy\NegocioTransaction;

/** Runs when the 15 minutes of a reserva run out. */
final class ExpireReservationJob implements ShouldQueue
{
    use Queueable;

    /** Attempts before the job is recorded as failed. */
    public int $tries = 5;

    /** @var list<int> seconds to wait before the second, third and later attempts */
    public array $backoff = [10, 60, 300];

    /** Carry the reserva and its negocio. */
    public function __construct(
        public readonly string $reservationId,
        public readonly string $negocioId,
    ) {}

    /** Expire the reserva inside a transaction of its negocio. */
    public function handle(NegocioTransaction $transaction): void
    {
        app()->instance(NegocioContext::class, new FixedNegocioContext(new NegocioId($this->negocioId)));

        $transaction->run($this->negocioId, fn (): bool => app(ExpireReservation::class)->execute($this->reservationId, now()->toDateTimeImmutable()));
    }
}
