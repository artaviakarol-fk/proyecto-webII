<?php

declare(strict_types=1);

namespace Src\Credit\Whatsapp\Infrastructure\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Src\Credit\Whatsapp\Application\Contracts\WhatsappLog;
use Src\Credit\Whatsapp\Application\DTOs\FiadoNotice;
use Src\Credit\Whatsapp\Application\UseCases\SendWhatsappMessage;
use Src\Shared\Infrastructure\Tenancy\NegocioTransaction;
use Throwable;

/**
 * Sends a message of WhatsApp. It runs in the queue, away from the request, so when WhatsApp fails the cash register
 * is not affected: the job tries again later and, when it gives up, the log keeps the message as failed.
 */
final class EnviarWhatsApp implements ShouldQueue
{
    use Queueable;

    /** Attempts before the message is marked as failed. */
    public int $tries = 5;

    /** @var list<int> seconds to wait before the second, third and later attempts */
    public array $backoff = [10, 60, 300, 900];

    /** Carry the message, its negocio and, for a notice, what it says. */
    public function __construct(
        public readonly string $messageId,
        public readonly string $negocioId,
        public readonly ?FiadoNotice $notice = null,
    ) {}

    /** Send the message inside a transaction of its negocio: a worker has no request to take the negocio from. */
    public function handle(NegocioTransaction $transaction, SendWhatsappMessage $send): void
    {
        $transaction->run($this->negocioId, fn () => $send->execute($this->messageId, $this->notice));
    }

    /** The queue gave up: the log keeps the error. */
    public function failed(?Throwable $exception): void
    {
        app(NegocioTransaction::class)->run($this->negocioId, fn () => app(WhatsappLog::class)->markFailed(
            $this->messageId,
            $exception?->getMessage() ?? 'El trabajo falló sin mensaje.',
        ));
    }
}
