<?php

declare(strict_types=1);

namespace Src\Inventory\Waitlist\Infrastructure\Persistence;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Src\Inventory\Shared\Domain\ValueObjects\ProductId;
use Src\Inventory\Waitlist\Application\Contracts\WaitlistReader;
use Src\Inventory\Waitlist\Application\Contracts\WaitlistUnits;
use Src\Inventory\Waitlist\Application\DTOs\WaitlistEntryDetails;
use Src\Inventory\Waitlist\Domain\Contracts\WaitlistRepository;
use Src\Inventory\Waitlist\Domain\Entities\WaitlistEntry;
use Src\Inventory\Waitlist\Domain\Exceptions\AlreadyInWaitlistException;
use Src\Inventory\Waitlist\Domain\Exceptions\ProductNotSoldOutException;
use Src\Inventory\Waitlist\Domain\ValueObjects\WaitlistEntryId;
use Src\Inventory\Waitlist\Domain\ValueObjects\WaitlistStatus;
use Src\Shared\Domain\ValueObjects\NegocioId;

/** The lines of the negocio in lista_espera, read and written with the query builder. */
final readonly class DatabaseWaitlist implements WaitlistReader, WaitlistRepository
{
    /** Receive the units, to count what is free while the product is locked. */
    public function __construct(private WaitlistUnits $units) {}

    /** Generate a time-ordered UUID, which also keeps the order of the line among clientes who joined together. */
    public function nextId(): WaitlistEntryId
    {
        return new WaitlistEntryId((string) Str::uuid7());
    }

    /** Lock the product, check it is sold out and insert the place; the partial unique index refuses a second one. */
    public function join(WaitlistEntry $entry): void
    {
        $now = CarbonImmutable::now()->toDateTimeImmutable();
        $available = $this->units->lockAvailable($entry->negocioId, $entry->productId, $now);
        $name = (string) DB::table('productos')->where('id', $entry->productId->value)->value('nombre');

        if ($available > 0) {
            throw ProductNotSoldOutException::create($name, $available);
        }

        try {
            DB::transaction(fn () => DB::table('lista_espera')->insert([
                'id' => $entry->id->value,
                'negocio_id' => $entry->negocioId->value,
                'producto_id' => $entry->productId->value,
                'usuario_id' => $entry->userId,
                'cantidad' => $entry->quantity,
                'estado' => $entry->status->value,
                'created_at' => $now,
                'updated_at' => $now,
            ]));
        } catch (UniqueConstraintViolationException) {
            throw AlreadyInWaitlistException::create($name);
        }
    }

    /** Write the status and the offer of the place. */
    public function save(WaitlistEntry $entry): void
    {
        DB::table('lista_espera')
            ->where('negocio_id', $entry->negocioId->value)
            ->where('id', $entry->id->value)
            ->update([
                'estado' => $entry->status->value,
                'reserva_id' => $entry->reservationId,
                'cantidad_ofrecida' => $entry->offeredQuantity,
                'oferta_expira_en' => $entry->offerExpiresAt,
                'updated_at' => now(),
            ]);
    }

    /** Lock the place and rebuild it. */
    public function findForUpdate(NegocioId $negocioId, WaitlistEntryId $id): ?WaitlistEntry
    {
        $row = DB::table('lista_espera')
            ->where('negocio_id', $negocioId->value)
            ->where('id', $id->value)
            ->lockForUpdate()
            ->first();

        return $row === null ? null : $this->entry($row);
    }

    /** Lock the clientes waiting for the product, in the order they joined. */
    public function waitingFor(NegocioId $negocioId, ProductId $productId): array
    {
        $rows = DB::table('lista_espera')
            ->where('negocio_id', $negocioId->value)
            ->where('producto_id', $productId->value)
            ->where('estado', WaitlistStatus::Waiting->value)
            ->orderBy('created_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        return array_values($rows->map(fn (object $row): WaitlistEntry => $this->entry($row))->all());
    }

    /** The open places of the cliente with their product and position. */
    public function openOf(NegocioId $negocioId, string $userId): array
    {
        return array_values($this->query($negocioId, $userId)
            ->whereIn('l.estado', [WaitlistStatus::Waiting->value, WaitlistStatus::Offered->value])
            ->orderBy('l.created_at')
            ->get()
            ->map(fn (object $row): WaitlistEntryDetails => $this->details($row))
            ->all());
    }

    /** One place of the cliente. */
    public function find(NegocioId $negocioId, string $userId, string $entryId): ?WaitlistEntryDetails
    {
        $row = $this->query($negocioId, $userId)->where('l.id', $entryId)->first();

        return $row === null ? null : $this->details($row);
    }

    /** The places of the cliente joined to their product, with how many wait ahead of each one. */
    private function query(NegocioId $negocioId, string $userId): Builder
    {
        return DB::table('lista_espera as l')
            ->join('productos as p', 'p.id', '=', 'l.producto_id')
            ->where('l.negocio_id', $negocioId->value)
            ->where('l.usuario_id', $userId)
            ->select(['l.*', 'p.nombre as producto'])
            ->selectSub(fn ($ahead) => $ahead->from('lista_espera as o')
                ->whereColumn('o.producto_id', 'l.producto_id')
                ->where('o.estado', WaitlistStatus::Waiting->value)
                ->where(fn ($before) => $before->whereColumn('o.created_at', '<', 'l.created_at')
                    ->orWhere(fn ($tie) => $tie->whereColumn('o.created_at', '=', 'l.created_at')->whereColumn('o.id', '<', 'l.id')))
                ->selectRaw('count(*)'), 'delante');
    }

    /** Map a row of the reader. */
    private function details(object $row): WaitlistEntryDetails
    {
        /** @var object{id: string, producto_id: string, producto: string, cantidad: int, estado: string, delante: int, cantidad_ofrecida: int|null, oferta_expira_en: string|null, created_at: string} $row */
        return new WaitlistEntryDetails(
            $row->id,
            $row->producto_id,
            $row->producto,
            (int) $row->cantidad,
            $row->estado,
            $row->estado === WaitlistStatus::Waiting->value ? (int) $row->delante + 1 : null,
            $row->cantidad_ofrecida === null ? null : (int) $row->cantidad_ofrecida,
            $row->oferta_expira_en === null ? null : CarbonImmutable::parse($row->oferta_expira_en)->toAtomString(),
            CarbonImmutable::parse($row->created_at)->toAtomString(),
        );
    }

    /** Rebuild a place from its row. */
    private function entry(object $row): WaitlistEntry
    {
        /** @var object{id: string, negocio_id: string, producto_id: string, usuario_id: string, cantidad: int, estado: string, reserva_id: string|null, cantidad_ofrecida: int|null, oferta_expira_en: string|null} $row */
        return WaitlistEntry::reconstitute(
            new WaitlistEntryId($row->id),
            new NegocioId($row->negocio_id),
            new ProductId($row->producto_id),
            $row->usuario_id,
            (int) $row->cantidad,
            WaitlistStatus::from($row->estado),
            $row->reserva_id,
            $row->cantidad_ofrecida === null ? null : (int) $row->cantidad_ofrecida,
            $row->oferta_expira_en === null ? null : new DateTimeImmutable($row->oferta_expira_en),
        );
    }
}
