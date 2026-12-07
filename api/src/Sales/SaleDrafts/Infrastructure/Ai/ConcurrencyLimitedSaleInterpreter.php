<?php

declare(strict_types=1);

namespace Src\Sales\SaleDrafts\Infrastructure\Ai;

use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Support\Facades\Log;
use Src\Sales\SaleDrafts\Application\Contracts\SaleInterpreter;
use Src\Sales\SaleDrafts\Application\DTOs\InterpretedSale;
use Src\Sales\SaleDrafts\Domain\Exceptions\SaleInterpreterUnavailableException;
use Src\Sales\SaleDrafts\Domain\ValueObjects\SaleText;

/**
 * Lets only a few drafts wait for the AI provider at the same time. Each draft takes one of the slots (a cache
 * lock); when all of them are taken, the draft gets a quick 503 instead of occupying one more PHP process for up
 * to 12 s, so a slow provider can never leave the rest of the API without processes to answer.
 *
 * The locks live in a store outside the database (the file cache by default), because every request runs inside
 * a database transaction and a lock written there would not be seen by the other requests until it commits.
 */
final readonly class ConcurrencyLimitedSaleInterpreter implements SaleInterpreter
{
    /** A lock expires on its own after this time, longer than the 12 s budget, in case a process dies holding it. */
    private const int LOCK_SECONDS = 20;

    public function __construct(
        private SaleInterpreter $interpreter,
        private LockProvider $locks,
        private int $slots,
    ) {}

    /** Take a free slot, ask the provider and free the slot; without a free slot, answer at once that it is busy. */
    public function interpret(SaleText $text, array $productNames, array $customerNames): InterpretedSale
    {
        for ($slot = 1; $slot <= $this->slots; $slot++) {
            $lock = $this->locks->lock("ia-borrador-{$slot}", self::LOCK_SECONDS);

            if (! $lock->get()) {
                continue;
            }

            try {
                return $this->interpreter->interpret($text, $productNames, $customerNames);
            } finally {
                $lock->release();
            }
        }

        Log::warning('El asistente de IA está ocupado.', ['borradores_simultaneos' => $this->slots]);

        throw SaleInterpreterUnavailableException::busy();
    }
}
