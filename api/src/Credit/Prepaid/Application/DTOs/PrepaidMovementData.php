<?php

declare(strict_types=1);

namespace Src\Credit\Prepaid\Application\DTOs;

/** One line of the prepaid ledger as the cliente sees it; the amount is positive and the type says its direction. */
final readonly class PrepaidMovementData
{
    /** Hold plain data; the amount is a decimal string in colones. */
    public function __construct(
        public string $id,
        public string $type,
        public string $amount,
        public ?string $saleId,
        public string $createdAt,
    ) {}
}
