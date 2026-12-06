<?php

declare(strict_types=1);

namespace Src\Credit\Whatsapp\Application\Support;

use Src\Credit\Whatsapp\Application\DTOs\FiadoNotice;

/** The words of the messages. They only say what the customer owes: there are no alerts about the limit. */
final class WhatsappTexts
{
    /** What the customer owes now. */
    public static function balance(string $name, string $balance): string
    {
        if ((float) $balance <= 0) {
            return "Hola, {$name}. En Minisúper Teresita le informamos que actualmente no tiene saldo pendiente.\n\n¡Gracias por su preferencia!";
        }

        return "Hola, {$name}. En Minisúper Teresita le informamos que su saldo pendiente es de ".self::amount($balance).".\n\n¡Gracias por su preferencia!";
    }

    /** The keywords the customer can write. */
    public static function help(): string
    {
        return "Minisúper Teresita\n\nPuede escribirnos una de estas palabras:\n• SALDO: le indica cuánto tiene pendiente.\n• AYUDA: muestra esta lista.";
    }

    /** The answer to a number that is not registered: it says nothing about any customer. */
    public static function unknown(): string
    {
        return "Hola, le saluda Minisúper Teresita. No encontramos este número en nuestro sistema.\n\nSi es cliente, por favor solicite en la tienda que lo registren. ¡Gracias!";
    }

    /**
     * The values of the template of the automatic notice, in the order its text uses them:
     * name, what happened ("un abono" or "una compra a fiado"), its amount and the new balance.
     *
     * @return list<string>
     */
    public static function noticeParameters(string $name, FiadoNotice $notice): array
    {
        return [
            $name,
            $notice->kind === 'abono' ? 'un abono' : 'una compra a fiado',
            self::amount($notice->amount),
            self::amount($notice->balance),
        ];
    }

    /**
     * The notice as a plain text, for the channels that have no templates: the same words of the template of Meta.
     *
     * @param  list<string>  $parameters  see noticeParameters()
     */
    public static function notice(array $parameters): string
    {
        [$name, $what, $amount, $balance] = [...$parameters, '', '', '', ''];

        return "Hola, {$name}. Minisúper Teresita le informa que registramos {$what} por {$amount}.\n\nSu saldo pendiente es de {$balance}.\n\n¡Gracias por su preferencia!";
    }

    /** An amount in colones: "₡12 500", or with cents when it has them, "₡12 500,50". */
    public static function amount(string $decimal): string
    {
        $cents = (int) round((float) $decimal * 100);

        if ($cents % 100 === 0) {
            return '₡'.number_format(intdiv($cents, 100), 0, ',', ' ');
        }

        return '₡'.number_format($cents / 100, 2, ',', ' ');
    }
}
