<?php

declare(strict_types=1);

namespace Src\Shared\Infrastructure\Logging;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\Events\TokenAuthenticated;

/**
 * Once the token of a request is accepted, every log line of that request says who asked, for which negocio and for
 * which route. Whoever the queued jobs of the request belong to travels with them, so a failure in the worker can be
 * traced back to its negocio.
 */
final readonly class AddAuthenticatedLogContext
{
    /** Add the account and the route to the context of the log. */
    public function handle(TokenAuthenticated $event): void
    {
        $account = $event->token->getRelationValue('tokenable');
        if (! $account instanceof Model) {
            return;
        }

        $who = array_filter([
            'usuario_id' => $account->getKey(),
            'negocio_id' => $account->getAttribute('negocio_id'),
            'rol' => $account->getAttribute('rol'),
        ], fn (mixed $value): bool => $value !== null);

        Log::shareContext([...$who, 'metodo' => request()->method(), 'ruta' => request()->path()]);
        Context::add($who);
    }
}
