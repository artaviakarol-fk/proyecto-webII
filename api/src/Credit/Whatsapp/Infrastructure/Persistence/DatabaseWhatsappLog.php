<?php

declare(strict_types=1);

namespace Src\Credit\Whatsapp\Infrastructure\Persistence;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Src\Credit\Whatsapp\Application\Contracts\WhatsappLog;
use Src\Credit\Whatsapp\Application\DTOs\OutgoingMessage;

/** The log of messages in mensajes_whatsapp. */
final readonly class DatabaseWhatsappLog implements WhatsappLog
{
    /** Longest error that is kept. */
    private const int ERROR_LENGTH = 500;

    /** Insert the message; the unique index on its WhatsApp id turns a repeated delivery into no insert. */
    public function recordIncoming(string $negocioId, string $whatsappId, string $phone, ?string $customerId, string $type, string $status): bool
    {
        return DB::table('mensajes_whatsapp')->insertOrIgnore([
            'id' => (string) Str::uuid7(),
            'negocio_id' => $negocioId,
            'cliente_id' => $customerId,
            'telefono' => $phone,
            'direccion' => 'entrante',
            'tipo' => $type,
            'estado' => $status,
            'whatsapp_id' => $whatsappId,
            'created_at' => now(),
            'updated_at' => now(),
        ]) > 0;
    }

    /** Count the incoming messages of the number since a moment. */
    public function incomingSince(string $phone, DateTimeImmutable $since): int
    {
        return DB::table('mensajes_whatsapp')
            ->where('telefono', $phone)
            ->where('direccion', 'entrante')
            ->where('created_at', '>=', $since)
            ->count();
    }

    /** Insert an outgoing message that waits for the queue. */
    public function queueOutgoing(string $negocioId, ?string $customerId, string $phone, string $type): string
    {
        $id = (string) Str::uuid7();

        DB::table('mensajes_whatsapp')->insert([
            'id' => $id,
            'negocio_id' => $negocioId,
            'cliente_id' => $customerId,
            'telefono' => $phone,
            'direccion' => 'saliente',
            'tipo' => $type,
            'estado' => 'en_cola',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    /** An outgoing message by id. */
    public function find(string $messageId): ?OutgoingMessage
    {
        $row = DB::table('mensajes_whatsapp')->where('id', $messageId)->where('direccion', 'saliente')->first();

        if ($row === null) {
            return null;
        }

        return new OutgoingMessage(
            (string) $row->id,
            (string) $row->negocio_id,
            $row->cliente_id === null ? null : (string) $row->cliente_id,
            (string) $row->telefono,
            (string) $row->tipo,
            (string) $row->estado,
        );
    }

    /** The message left. */
    public function markSent(string $messageId, string $whatsappId): void
    {
        DB::table('mensajes_whatsapp')->where('id', $messageId)->update([
            'estado' => 'enviado',
            'whatsapp_id' => $whatsappId,
            'error' => null,
            'updated_at' => now(),
        ]);
    }

    /** The queue gave up: the message keeps the start of the error. */
    public function markFailed(string $messageId, string $error): void
    {
        DB::table('mensajes_whatsapp')->where('id', $messageId)->update([
            'estado' => 'fallido',
            'error' => mb_substr($error, 0, self::ERROR_LENGTH),
            'updated_at' => now(),
        ]);
    }
}
