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
     * The line of clientes waiting for a sold-out product (US-402). The position is not stored: it is the order in
     * which they joined, so leaving the line never makes anybody renumber the others. When units arrive, the first one
     * gets a reserva for a limited time ("ofrecida"); if it does not pay in time, the next one gets it.
     */
    public function up(): void
    {
        Schema::create('lista_espera', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('negocio_id')->constrained('negocios')->cascadeOnDelete();
            $table->foreignUuid('producto_id')->constrained('productos');
            $table->foreignUuid('usuario_id')->constrained('users')->cascadeOnDelete();
            $table->integer('cantidad');
            $table->string('estado', 12)->default('en_espera');
            $table->foreignUuid('reserva_id')->nullable()->constrained('reservas')->nullOnDelete();
            $table->integer('cantidad_ofrecida')->nullable();
            $table->timestampTz('oferta_expira_en')->nullable();
            $table->timestampsTz();

            $table->index(['negocio_id', 'producto_id', 'estado', 'created_at']);
            $table->index(['negocio_id', 'usuario_id', 'estado']);
        });

        DB::statement('ALTER TABLE lista_espera ADD CONSTRAINT lista_espera_cantidad_check CHECK (cantidad BETWEEN 1 AND 100)');
        DB::statement("ALTER TABLE lista_espera ADD CONSTRAINT lista_espera_estado_check CHECK (estado IN ('en_espera', 'ofrecida', 'atendida', 'vencida', 'cancelada'))");
        // Una oferta siempre tiene su reserva, su cantidad y su vencimiento.
        DB::statement(<<<'SQL'
            ALTER TABLE lista_espera ADD CONSTRAINT lista_espera_oferta_check CHECK (
                estado = 'en_espera'
                OR estado = 'cancelada'
                OR (reserva_id IS NOT NULL AND cantidad_ofrecida BETWEEN 1 AND cantidad AND oferta_expira_en IS NOT NULL)
            )
            SQL);
        // Un cliente no puede estar dos veces en la fila del mismo producto.
        DB::statement("CREATE UNIQUE INDEX lista_espera_una_vez_por_producto ON lista_espera (usuario_id, producto_id) WHERE estado IN ('en_espera', 'ofrecida')");

        RowLevelSecurity::enable('lista_espera');
    }

    /** Drop the line. */
    public function down(): void
    {
        RowLevelSecurity::disable('lista_espera');
        Schema::dropIfExists('lista_espera');
    }
};
