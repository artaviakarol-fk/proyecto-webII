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
     * The messages that go through WhatsApp (US-505): what the customers write and what the system answers or notices.
     * The text is not stored, only what kind of message it was and how it went. An incoming message is stored once:
     * the id that WhatsApp gives it is unique, so a notification that arrives twice is answered once.
     */
    public function up(): void
    {
        Schema::create('mensajes_whatsapp', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('negocio_id')->constrained('negocios')->cascadeOnDelete();
            $table->foreignUuid('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $table->string('telefono', 20);
            $table->string('direccion', 8);
            $table->string('tipo', 12);
            $table->string('estado', 10);
            $table->string('whatsapp_id', 120)->nullable();
            $table->text('error')->nullable();
            $table->timestampsTz();

            $table->index(['negocio_id', 'telefono', 'direccion', 'created_at']);
        });

        DB::statement("ALTER TABLE mensajes_whatsapp ADD CONSTRAINT mensajes_whatsapp_direccion_check CHECK (direccion IN ('entrante', 'saliente'))");
        DB::statement("ALTER TABLE mensajes_whatsapp ADD CONSTRAINT mensajes_whatsapp_tipo_check CHECK (tipo IN ('saldo', 'ayuda', 'desconocido', 'aviso', 'limite'))");
        DB::statement("ALTER TABLE mensajes_whatsapp ADD CONSTRAINT mensajes_whatsapp_estado_check CHECK (estado IN ('recibido', 'en_cola', 'enviado', 'fallido', 'ignorado'))");
        // Un mensaje entrante se guarda una sola vez: es la idempotencia por el id de WhatsApp.
        DB::statement("CREATE UNIQUE INDEX mensajes_whatsapp_entrante_unico ON mensajes_whatsapp (negocio_id, whatsapp_id) WHERE direccion = 'entrante'");

        RowLevelSecurity::enable('mensajes_whatsapp');
    }

    /** Drop the messages. */
    public function down(): void
    {
        RowLevelSecurity::disable('mensajes_whatsapp');
        Schema::dropIfExists('mensajes_whatsapp');
    }
};
