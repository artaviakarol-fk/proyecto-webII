<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Src\Shared\Infrastructure\Persistence\RowLevelSecurity;

return new class extends Migration
{
    /**
     * Keep the prepaid balance of each cliente (US-401, the "bonos" of the statement) like the fiado: a ledger of
     * movements that are only added, and one row per cliente with the balance that the ledger moves through a trigger.
     * A recarga and a devolución add to the balance and a compra takes from it; the balance never goes below zero.
     */
    public function up(): void
    {
        Schema::create('saldos_prepago', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('negocio_id')->constrained('negocios')->cascadeOnDelete();
            $table->foreignUuid('usuario_id')->constrained('users')->restrictOnDelete();
            $table->decimal('saldo', 12, 2)->default(0);
            $table->timestampsTz();

            $table->unique('usuario_id');
            $table->index(['negocio_id', 'usuario_id']);
        });

        // Última barrera: aunque la aplicación fallara, el saldo nunca queda negativo.
        DB::statement('ALTER TABLE saldos_prepago ADD CONSTRAINT saldos_prepago_saldo_check CHECK (saldo >= 0)');

        Schema::create('movimientos_prepago', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('negocio_id')->constrained('negocios')->cascadeOnDelete();
            $table->foreignUuid('saldo_id')->constrained('saldos_prepago')->restrictOnDelete();
            $table->string('tipo', 12);
            $table->decimal('monto', 12, 2);
            $table->foreignUuid('venta_id')->nullable()->constrained('ventas')->restrictOnDelete();
            $table->foreignUuid('registrado_por')->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['negocio_id', 'saldo_id', 'created_at']);
        });

        // Una recarga no tiene venta; una compra y su devolución sí. El monto siempre es positivo.
        DB::statement(<<<'SQL'
            ALTER TABLE movimientos_prepago
                ADD CONSTRAINT movimientos_prepago_tipo_check CHECK (
                    (tipo = 'recarga' AND venta_id IS NULL)
                    OR (tipo IN ('compra', 'devolucion') AND venta_id IS NOT NULL)
                ),
                ADD CONSTRAINT movimientos_prepago_monto_check CHECK (monto > 0)
            SQL);

        // Una venta se cobra del saldo una sola vez y se devuelve una sola vez.
        DB::statement("CREATE UNIQUE INDEX movimientos_prepago_compra_unique ON movimientos_prepago (venta_id) WHERE tipo = 'compra'");
        DB::statement("CREATE UNIQUE INDEX movimientos_prepago_devolucion_unique ON movimientos_prepago (venta_id) WHERE tipo = 'devolucion'");

        DB::statement('ALTER TABLE ventas DROP CONSTRAINT ventas_metodo_pago_check');
        DB::statement("ALTER TABLE ventas ADD CONSTRAINT ventas_metodo_pago_check CHECK (metodo_pago IN ('efectivo', 'tarjeta', 'sinpe_movil', 'fiado', 'saldo'))");

        RowLevelSecurity::enable('saldos_prepago');
        RowLevelSecurity::enable('movimientos_prepago');

        // La aplicación crea la fila del saldo, pero nunca escribe el saldo ni cambia o borra un movimiento.
        $role = $this->applicationRole();
        DB::statement("REVOKE INSERT, UPDATE, DELETE, TRUNCATE ON saldos_prepago FROM {$role}");
        DB::statement("GRANT INSERT (id, negocio_id, usuario_id, created_at, updated_at) ON saldos_prepago TO {$role}");
        // FOR UPDATE necesita el permiso UPDATE sobre alguna columna: se le da solo updated_at.
        DB::statement("GRANT UPDATE (updated_at) ON saldos_prepago TO {$role}");
        DB::statement("REVOKE UPDATE, DELETE, TRUNCATE ON movimientos_prepago FROM {$role}");

        DB::unprepared(<<<'SQL'
            -- Mueve el saldo con cada movimiento. Corre con los permisos del dueño del esquema, porque la aplicación
            -- no puede escribir el saldo; la política de cada negocio sigue aplicando.
            CREATE OR REPLACE FUNCTION fn_aplicar_movimiento_prepago() RETURNS trigger
                LANGUAGE plpgsql
                SECURITY DEFINER
                SET search_path = public
            AS $$
            BEGIN
                UPDATE saldos_prepago
                   SET saldo = saldo + CASE NEW.tipo WHEN 'compra' THEN -NEW.monto ELSE NEW.monto END,
                       updated_at = now()
                 WHERE id = NEW.saldo_id
                   AND negocio_id = NEW.negocio_id;

                IF NOT FOUND THEN
                    RAISE EXCEPTION 'El saldo % no pertenece al negocio del movimiento.', NEW.saldo_id
                        USING ERRCODE = 'foreign_key_violation';
                END IF;

                RETURN NEW;
            END;
            $$;

            CREATE TRIGGER trg_movimientos_prepago_aplicar
                AFTER INSERT ON movimientos_prepago
                FOR EACH ROW
                EXECUTE FUNCTION fn_aplicar_movimiento_prepago();

            -- Ni siquiera el dueño del esquema cambia o borra un movimiento: se corrige con otro.
            CREATE OR REPLACE FUNCTION fn_rechazar_cambio_movimiento_prepago() RETURNS trigger
                LANGUAGE plpgsql
                SECURITY INVOKER
                SET search_path = public
            AS $$
            BEGIN
                RAISE EXCEPTION 'Los movimientos del saldo prepagado no se cambian ni se borran; se registra uno nuevo.';
            END;
            $$;

            CREATE TRIGGER trg_movimientos_prepago_inmutables
                BEFORE UPDATE OR DELETE ON movimientos_prepago
                FOR EACH ROW
                EXECUTE FUNCTION fn_rechazar_cambio_movimiento_prepago();
            SQL);
    }

    /** Drop the ledger and the balances, and go back to the ways of paying without the balance. */
    public function down(): void
    {
        DB::statement('ALTER TABLE ventas DROP CONSTRAINT ventas_metodo_pago_check');
        DB::statement("ALTER TABLE ventas ADD CONSTRAINT ventas_metodo_pago_check CHECK (metodo_pago IN ('efectivo', 'tarjeta', 'sinpe_movil', 'fiado'))");

        RowLevelSecurity::disable('movimientos_prepago');
        RowLevelSecurity::disable('saldos_prepago');
        Schema::dropIfExists('movimientos_prepago');
        Schema::dropIfExists('saldos_prepago');
        DB::statement('DROP FUNCTION IF EXISTS fn_aplicar_movimiento_prepago()');
        DB::statement('DROP FUNCTION IF EXISTS fn_rechazar_cambio_movimiento_prepago()');
    }

    /** Role the application connects with, quoted as an identifier. */
    private function applicationRole(): string
    {
        $name = config('database.connections.pgsql.username');

        return '"'.str_replace('"', '""', is_string($name) ? $name : '').'"';
    }
};
