<?php

declare(strict_types=1);

namespace Src\Inventory\Waitlist\Application\UseCases;

use Src\Inventory\Waitlist\Application\Contracts\WaitlistReader;
use Src\Inventory\Waitlist\Application\DTOs\WaitlistEntryDetails;
use Src\Shared\Domain\Contracts\CurrentUser;
use Src\Shared\Domain\Contracts\NegocioContext;

/** The cliente of the request sees the lines it is in; the cliente comes from the token. */
final readonly class ListMyWaitlist
{
    /** Receive the ports of the negocio, the cliente and the reader. */
    public function __construct(
        private NegocioContext $context,
        private CurrentUser $user,
        private WaitlistReader $reader,
    ) {}

    /**
     * The open places of the cliente.
     *
     * @return list<WaitlistEntryDetails>
     */
    public function execute(): array
    {
        return $this->reader->openOf($this->context->current(), $this->user->id());
    }
}
