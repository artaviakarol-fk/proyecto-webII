<?php

declare(strict_types=1);

namespace Src\Inventory\Waitlist\Infrastructure\Inventory;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Src\Inventory\Products\Domain\Exceptions\ProductNotFoundException;
use Src\Inventory\Reservations\Domain\Contracts\ReservationRepository;
use Src\Inventory\Reservations\Domain\Entities\Reservation;
use Src\Inventory\Reservations\Domain\ValueObjects\ReservationStatus;
use Src\Inventory\Shared\Domain\ValueObjects\ProductId;
use Src\Inventory\Waitlist\Application\Contracts\WaitlistUnits;
use Src\Shared\Domain\ValueObjects\NegocioId;

/**
 * The units of the line through the reservas of the shop: an offer is an ordinary reserva of the cliente, so it shows
 * in its purchase, counts as held for everybody else and is paid like any other (with a gateway or the balance).
 */
final readonly class InventoryWaitlistUnits implements WaitlistUnits
{
    /** The expired units still on the shelf, which cannot be sold. */
    private const string EXPIRED_ON_THE_SHELF = 'activa';

    /** Receive the reservas of the shop. */
    public function __construct(private ReservationRepository $reservations) {}

    /** Lock the product row and count the stock that nobody holds and that is not expired. */
    public function lockAvailable(NegocioId $negocioId, ProductId $productId, DateTimeImmutable $now): int
    {
        $product = DB::table('productos')
            ->where('negocio_id', $negocioId->value)
            ->where('id', $productId->value)
            ->whereNull('deleted_at')
            ->lockForUpdate()
            ->first(['stock']) ?? throw ProductNotFoundException::create();

        $expired = (int) DB::table('unidades_vencidas')
            ->where('negocio_id', $negocioId->value)
            ->where('producto_id', $productId->value)
            ->where('estado', self::EXPIRED_ON_THE_SHELF)
            ->sum('cantidad');

        $held = (int) DB::table('reservas')
            ->where('negocio_id', $negocioId->value)
            ->where('producto_id', $productId->value)
            ->where('estado', ReservationStatus::Active->value)
            ->where('expira_en', '>', $now)
            ->sum('cantidad');

        return max(0, (int) $product->stock - $expired - $held);
    }

    /** Hold the units with a new reserva of the cliente, through the repository of the reservas. */
    public function hold(NegocioId $negocioId, ProductId $productId, string $userId, int $units, DateTimeImmutable $now): array
    {
        $reservation = Reservation::hold($this->reservations->nextId(), $negocioId, $productId, $userId, $units, $now);
        $this->reservations->save($reservation);

        return ['id' => $reservation->id->value, 'expires_at' => $reservation->expiresAt];
    }

    /** Read whether the reserva was paid, still holds its units or not any more. */
    public function statusOf(NegocioId $negocioId, string $reservationId, DateTimeImmutable $now): string
    {
        $row = DB::table('reservas')
            ->where('negocio_id', $negocioId->value)
            ->where('id', $reservationId)
            ->first(['estado', 'expira_en']);

        return match (true) {
            $row === null => 'libre',
            $row->estado === ReservationStatus::Confirmed->value => 'confirmada',
            $row->estado === ReservationStatus::Active->value && new DateTimeImmutable((string) $row->expira_en) > $now => 'activa',
            default => 'libre',
        };
    }

    /** Cancel the reserva if it is still active. */
    public function release(NegocioId $negocioId, string $reservationId, DateTimeImmutable $now): void
    {
        DB::table('reservas')
            ->where('negocio_id', $negocioId->value)
            ->where('id', $reservationId)
            ->where('estado', ReservationStatus::Active->value)
            ->update(['estado' => ReservationStatus::Cancelled->value, 'updated_at' => $now]);
    }
}
