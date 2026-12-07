<?php

declare(strict_types=1);

namespace Src\Credit\Whatsapp\Application\Support;

/** Phone numbers as WhatsApp writes them (digits with the country code) and as the customers are registered ("8888-8888"). */
final class PhoneDigits
{
    /** Costa Rica: the numbers are 8 digits and the country code is 506. */
    private const string COUNTRY_CODE = '506';

    private const int LOCAL_LENGTH = 8;

    /** Only the digits of a number. */
    public static function digits(string $phone): string
    {
        return preg_replace('/\D/', '', $phone) ?? '';
    }

    /** The last eight digits, which are the same with or without the country code. */
    public static function local(string $phone): string
    {
        return substr(self::digits($phone), -self::LOCAL_LENGTH);
    }

    /** The number with its country code, to write to it: "8888-8888" becomes "50688888888". */
    public static function international(string $phone): string
    {
        $digits = self::digits($phone);

        return strlen($digits) === self::LOCAL_LENGTH ? self::COUNTRY_CODE.$digits : $digits;
    }
}
