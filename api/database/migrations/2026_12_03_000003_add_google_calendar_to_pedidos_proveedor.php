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
     * Extra #36: the orders to suppliers also go to a Google Calendar of the negocio, one all-day event for the day
     * to order and one for the delivery. Each negocio connects its own calendar (calendarios_negocio), so the orders
     * of one negocio never land in the calendar of another. The order keeps the ids of its two events and how the
     * last sync went, so a job that runs twice updates the same events instead of repeating them.
     */
    public function up(): void
    {
        Schema::create('calendarios_negocio', function (Blueprint $table): void {
            $table->foreignUuid('negocio_id')->primary()->constrained('negocios')->cascadeOnDelete();
            $table->string('calendario_id', 255);
            $table->foreignUuid('conectado_por')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
        });

        RowLevelSecurity::enable('calendarios_negocio');

        Schema::table('pedidos_proveedor', function (Blueprint $table): void {
            $table->string('evento_pedido_google', 255)->nullable();
            $table->string('evento_entrega_google', 255)->nullable();
            $table->string('calendario_estado', 14)->default('sin_calendario');
            $table->string('calendario_error', 500)->nullable();
        });

        DB::statement("ALTER TABLE pedidos_proveedor ADD CONSTRAINT pedidos_proveedor_calendario_estado_check CHECK (calendario_estado IN ('sin_calendario', 'pendiente', 'sincronizado', 'fallido'))");
    }

    /** Drop the calendar of the negocios and the events of the orders. */
    public function down(): void
    {
        DB::statement('ALTER TABLE pedidos_proveedor DROP CONSTRAINT pedidos_proveedor_calendario_estado_check');

        Schema::table('pedidos_proveedor', function (Blueprint $table): void {
            $table->dropColumn(['evento_pedido_google', 'evento_entrega_google', 'calendario_estado', 'calendario_error']);
        });

        RowLevelSecurity::disable('calendarios_negocio');
        Schema::dropIfExists('calendarios_negocio');
    }
};
