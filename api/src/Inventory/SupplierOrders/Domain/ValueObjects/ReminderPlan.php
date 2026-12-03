<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Domain\ValueObjects;

use DateTimeImmutable;
use DateTimeZone;

/**
 * When the reminders of an order go out: for the day to order and for the day of the delivery, one the day before and
 * one the same day, at 7 a. m. in Costa Rica. A moment that already passed is left out.
 */
final readonly class ReminderPlan
{
    /** The hour of the morning when the reminders go out. */
    public const string HOUR = '07:00';

    /** The time zone of the negocio. */
    public const string TIME_ZONE = 'America/Costa_Rica';

    /**
     * The reminders still to come, each one with its kind, how early it is and its moment.
     *
     * @return list<array{type: string, notice: string, at: DateTimeImmutable}>
     */
    public static function for(DateTimeImmutable $orderDate, DateTimeImmutable $deliveryDate, DateTimeImmutable $now): array
    {
        $zone = new DateTimeZone(self::TIME_ZONE);
        $plan = [];

        foreach (['pedido' => $orderDate, 'entrega' => $deliveryDate] as $type => $date) {
            foreach (['dia_antes' => '-1 day', 'mismo_dia' => '+0 days'] as $notice => $shift) {
                $at = new DateTimeImmutable($date->format('Y-m-d').' '.self::HOUR, $zone)->modify($shift);

                if ($at > $now) {
                    $plan[] = ['type' => $type, 'notice' => $notice, 'at' => $at];
                }
            }
        }

        return $plan;
    }
}
