<?php

declare(strict_types=1);

namespace Src\Inventory\Waitlist\Infrastructure\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Src\Inventory\Waitlist\Application\UseCases\ExpireWaitlistOffer;
use Src\Shared\Domain\Contracts\NegocioContext;
use Src\Shared\Domain\ValueObjects\NegocioId;
use Src\Shared\Infrastructure\Tenancy\FixedNegocioContext;
use Src\Shared\Infrastructure\Tenancy\NegocioTransaction;

/** Runs when the offer of a place in the line runs out, the "ExpirarOfertaListaEspera" of the issue. */
final class ExpireWaitlistOfferJob implements ShouldQueue
{
    use Queueable;

    /** Attempts before the job is recorded as failed. */
    public int $tries = 5;

    /** @var list<int> seconds to wait before the second, third and later attempts */
    public array $backoff = [10, 60, 300];

    /** Carry the place and its negocio. */
    public function __construct(
        public readonly string $entryId,
        public readonly string $negocioId,
    ) {}

    /** Close the offer inside a transaction of its negocio: a worker has no request to take the negocio from. */
    public function handle(NegocioTransaction $transaction): void
    {
        app()->instance(NegocioContext::class, new FixedNegocioContext(new NegocioId($this->negocioId)));

        $transaction->run($this->negocioId, fn (): string => app(ExpireWaitlistOffer::class)->execute(
            $this->entryId,
            now()->toDateTimeImmutable(),
        ));
    }
}
