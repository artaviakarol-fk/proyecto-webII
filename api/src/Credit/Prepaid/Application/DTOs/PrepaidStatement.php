<?php

declare(strict_types=1);

namespace Src\Credit\Prepaid\Application\DTOs;

/** The balance of a cliente and its latest movements, the newest first. */
final readonly class PrepaidStatement
{
    /**
     * Hold the balance as a decimal string and the movements.
     *
     * @param  list<PrepaidMovementData>  $movements
     */
    public function __construct(
        public string $balance,
        public array $movements,
    ) {}
}
