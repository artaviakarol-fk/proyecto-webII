<?php

declare(strict_types=1);

namespace Src\Credit\Whatsapp\Application\DTOs;

/** An automatic notice that waits in the log: the id of its message and what it says. */
final readonly class QueuedNotice
{
    /** Carry the id of the message and the notice. */
    public function __construct(
        public string $messageId,
        public FiadoNotice $notice,
    ) {}
}
