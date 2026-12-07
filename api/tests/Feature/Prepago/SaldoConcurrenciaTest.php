<?php

declare(strict_types=1);

namespace Tests\Feature\Prepago;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Src\Identity\Users\Domain\ValueObjects\Role;
use Src\Identity\Users\Infrastructure\Persistence\Models\UserModel;
use Src\Inventory\Products\Infrastructure\Persistence\Models\ProductModel;
use Src\Negocios\Profile\Infrastructure\Persistence\Models\NegocioModel;
use Tests\Support\RefreshDatabaseAsOwner;
use Tests\Support\Shared\ScopesQueriesToNegocio;
use Tests\TestCase;

/**
 * The prepaid balance never goes below zero, not even with two purchases of the same cliente at the same time. The
 * balance row is locked before it is read, so the second purchase waits and then sees what the first one left; and
 * the CHECK of the table refuses a negative balance even if the application ever skipped that check.
 */
final class SaldoConcurrenciaTest extends TestCase
{
    use RefreshDatabaseAsOwner, ScopesQueriesToNegocio;

    private NegocioModel $negocio;

    private UserModel $ana;

    private ProductModel $leche;

    private ProductModel $arroz;

    /** Ana has ₡3 000 of balance; milk costs ₡1 000 and rice ₡2 000. */
    protected function setUp(): void
    {
        parent::setUp();

        $this->negocio = NegocioModel::factory()->create();
        $this->ana = UserModel::factory()->role(Role::Cliente)->create(['negocio_id' => $this->negocio->id, 'correo' => 'ana@cliente.test']);
        $this->leche = ProductModel::factory()->create(['negocio_id' => $this->negocio->id, 'precio_venta' => '1000.00', 'stock' => 20]);
        $this->arroz = ProductModel::factory()->create(['negocio_id' => $this->negocio->id, 'precio_venta' => '2000.00', 'stock' => 20]);

        $caja = UserModel::factory()->role(Role::Cajero)->create(['negocio_id' => $this->negocio->id]);
        Sanctum::actingAs($caja, Role::Cajero->abilities());
        $this->postJson('/api/v1/saldo-prepago/recargas', ['correo' => 'ana@cliente.test', 'monto' => 3000])->assertCreated();
    }

    /**
     * Two purchases that each fit but together pass the balance: the first is paid and the second is refused, so the
     * balance is never negative and only one compra is in the ledger.
     */
    public function test_two_purchases_at_the_same_time_cannot_pass_the_balance(): void
    {
        Sanctum::actingAs($this->ana, Role::Cliente->abilities());

        $this->reserve($this->arroz, 1);
        $this->postJson('/api/v1/compras/saldo')->assertCreated()->assertJsonPath('data.saldo_restante', 1000);

        $this->reserve($this->arroz, 1);
        $this->postJson('/api/v1/compras/saldo')->assertConflict();

        $this->scopeQueriesTo($this->negocio->id);
        $this->assertSame('1000.00', DB::table('saldos_prepago')->where('usuario_id', $this->ana->id)->value('saldo'));
        $this->assertSame(1, DB::table('movimientos_prepago')->where('tipo', 'compra')->count());
    }

    /** The balance row is locked (SELECT ... FOR UPDATE) before the compra is written. */
    public function test_the_balance_row_is_locked_before_the_purchase_is_written(): void
    {
        Sanctum::actingAs($this->ana, Role::Cliente->abilities());
        $this->reserve($this->leche, 1);
        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        $this->postJson('/api/v1/compras/saldo')->assertCreated();

        $lock = array_search(true, array_map(fn (string $sql): bool => str_contains($sql, 'from "saldos_prepago"') && str_contains($sql, 'for update'), $queries), true);
        $insert = array_search(true, array_map(fn (string $sql): bool => str_contains($sql, 'insert into "movimientos_prepago"'), $queries), true);
        $this->assertIsInt($lock, 'The balance row is never locked.');
        $this->assertIsInt($insert);
        $this->assertLessThan($insert, $lock);
    }

    /** Even writing straight to the database, a compra larger than the balance is refused by the CHECK. */
    public function test_the_database_refuses_a_negative_balance(): void
    {
        $this->scopeQueriesTo($this->negocio->id);
        $account = DB::table('saldos_prepago')->where('usuario_id', $this->ana->id)->value('id');
        $sale = $this->paidSale();

        try {
            DB::table('movimientos_prepago')->insert([
                'id' => (string) Str::uuid7(),
                'negocio_id' => $this->negocio->id,
                'saldo_id' => $account,
                'tipo' => 'compra',
                'monto' => '3000.01',
                'venta_id' => $sale,
                'registrado_por' => $this->ana->id,
            ]);
            $this->fail('The database accepted a negative balance.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('saldos_prepago_saldo_check', $exception->getMessage());
        }
    }

    /** The application cannot write the balance by hand: only the ledger moves it. */
    public function test_the_application_cannot_write_the_balance(): void
    {
        $this->scopeQueriesTo($this->negocio->id);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('permission denied');
        DB::table('saldos_prepago')->where('usuario_id', $this->ana->id)->update(['saldo' => '999999.00']);
    }

    /** Ana holds units of a product. */
    private function reserve(ProductModel $product, int $quantity): void
    {
        $this->postJson('/api/v1/reservas', ['producto_id' => $product->id, 'cantidad' => $quantity])->assertCreated();
    }

    /** A sale of the negocio to tie the movement to. */
    private function paidSale(): string
    {
        $caja = UserModel::factory()->role(Role::Cajero)->create(['negocio_id' => $this->negocio->id]);
        Sanctum::actingAs($caja, Role::Cajero->abilities());

        return (string) $this->postJson('/api/v1/ventas', ['lineas' => [['producto_id' => $this->leche->id, 'cantidad' => 1]]])->assertCreated()->json('data.id');
    }
}
