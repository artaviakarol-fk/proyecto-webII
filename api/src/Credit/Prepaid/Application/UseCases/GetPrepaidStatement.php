<?php

declare(strict_types=1);

namespace Src\Credit\Prepaid\Application\UseCases;

use Src\Credit\Prepaid\Application\Contracts\PrepaidMovementReader;
use Src\Credit\Prepaid\Application\DTOs\PrepaidStatement;
use Src\Credit\Prepaid\Domain\Contracts\PrepaidLedger;
use Src\Credit\Prepaid\Domain\ValueObjects\PrepaidCustomerId;
use Src\Shared\Domain\Contracts\CurrentUser;
use Src\Shared\Domain\Contracts\NegocioContext;

/** The cliente of the request sees its own balance and its latest movements; nobody can ask for another one. */
final readonly class GetPrepaidStatement
{
    /** How many movements the statement shows. */
    public const int LATEST = 20;

    /** Receive the ports of the negocio, the cliente, the ledger and its reader. */
    public function __construct(
        private NegocioContext $context,
        private CurrentUser $user,
        private PrepaidLedger $ledger,
        private PrepaidMovementReader $movements,
    ) {}

    /** Read the balance and the latest movements of the cliente of the token. */
    public function execute(): PrepaidStatement
    {
        $negocioId = $this->context->current();
        $customerId = new PrepaidCustomerId($this->user->id());

        return new PrepaidStatement(
            $this->ledger->balanceOf($negocioId, $customerId)->toDecimal(),
            $this->movements->latestOf($negocioId, $customerId, self::LATEST),
        );
    }
}
