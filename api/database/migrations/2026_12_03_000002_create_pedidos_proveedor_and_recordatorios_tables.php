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
     * US-403: the administration schedules its orders to suppliers (when to order and when the delivery arrives) and
     * the system reminds it the day before and the same day, at 7 a. m., with jobs in the queue. A reminder that the
     * queue could not deliver stays recorded with its attempts and its error. The system never orders anything itself.
     *
     * The reservas also get the state "vencida": a queued job marks them when their 15 minutes run out.
     */
    public function up(): void
    {
        Schema::create('pedidos_proveedor', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('negocio_id')->constrained('negocios')->cascadeOnDelete();
            $table->string('proveedor', 120);
            $table->string('detalle', 500)->nullable();
            $table->date('fecha_pedido');
            $table->date('fecha_entrega');
            $table->string('estado', 12)->default('programado');
            $table->foreignUuid('creado_por')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();

            $table->index(['negocio_id', 'estado', 'fecha_entrega']);
        });

        DB::statement("ALTER TABLE pedidos_proveedor ADD CONSTRAINT pedidos_proveedor_estado_check CHECK (estado IN ('programado', 'recibido', 'cancelado'))");
        DB::statement('ALTER TABLE pedidos_proveedor ADD CONSTRAINT pedidos_proveedor_fechas_check CHECK (fecha_entrega >= fecha_pedido)');

        Schema::create('recordatorios', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('negocio_id')->constrained('negocios')->cascadeOnDelete();
            $table->foreignUuid('pedido_id')->constrained('pedidos_proveedor')->cascadeOnDelete();
            $table->string('tipo', 10);
            $table->string('anticipacion', 10);
            $table->timestampTz('programado_para');
            $table->string('estado', 12)->default('programado');
            $table->integer('intentos')->default(0);
            $table->string('ultimo_error', 500)->nullable();
            $table->timestampTz('enviado_en')->nullable();
            $table->timestampTz('leido_en')->nullable();
            $table->timestampsTz();

            $table->unique(['pedido_id', 'tipo', 'anticipacion']);
            $table->index(['negocio_id', 'estado', 'programado_para']);
        });

        DB::statement("ALTER TABLE recordatorios ADD CONSTRAINT recordatorios_tipo_check CHECK (tipo IN ('pedido', 'entrega'))");
        DB::statement("ALTER TABLE recordatorios ADD CONSTRAINT recordatorios_anticipacion_check CHECK (anticipacion IN ('dia_antes', 'mismo_dia'))");
        DB::statement("ALTER TABLE recordatorios ADD CONSTRAINT recordatorios_estado_check CHECK (estado IN ('programado', 'enviado', 'descartado', 'fallido'))");

        RowLevelSecurity::enable('pedidos_proveedor');
        RowLevelSecurity::enable('recordatorios');

        DB::statement('ALTER TABLE reservas DROP CONSTRAINT reservas_estado_check');
        DB::statement("ALTER TABLE reservas ADD CONSTRAINT reservas_estado_check CHECK (estado IN ('activa', 'cancelada', 'confirmada', 'vencida'))");
    }

    /** Drop the orders and their reminders, and the "vencida" state of the reservas. */
    public function down(): void
    {
        DB::statement("UPDATE reservas SET estado = 'activa' WHERE estado = 'vencida'");
        DB::statement('ALTER TABLE reservas DROP CONSTRAINT reservas_estado_check');
        DB::statement("ALTER TABLE reservas ADD CONSTRAINT reservas_estado_check CHECK (estado IN ('activa', 'cancelada', 'confirmada'))");

        RowLevelSecurity::disable('recordatorios');
        RowLevelSecurity::disable('pedidos_proveedor');
        Schema::dropIfExists('recordatorios');
        Schema::dropIfExists('pedidos_proveedor');
    }
};
