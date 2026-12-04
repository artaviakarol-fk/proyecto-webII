<?php

declare(strict_types=1);

namespace Tests\Feature\Shared;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Src\Identity\Users\Domain\ValueObjects\Role;
use Src\Identity\Users\Infrastructure\Persistence\Models\UserModel;
use Src\Negocios\Profile\Infrastructure\Persistence\Models\NegocioModel;
use Tests\Support\RefreshDatabaseAsOwner;
use Tests\TestCase;

final class OperationsPanelTest extends TestCase
{
    use RefreshDatabaseAsOwner;

    private const string ENDPOINT = '/api/v1/plataforma/operacion';

    /** A quiet system: nothing waits and nothing failed. */
    public function test_a_quiet_system_reports_everything_in_order(): void
    {
        $this->superadmin();

        $this->getJson(self::ENDPOINT)
            ->assertOk()
            ->assertJsonPath('data.estado', 'ok')
            ->assertJsonPath('data.base_de_datos', 'ok')
            ->assertJsonPath('data.cola.estado', 'ok')
            ->assertJsonPath('data.cola.pendientes', 0)
            ->assertJsonPath('data.cola.fallidas', 0)
            ->assertJsonPath('data.cola.espera_mas_antigua_s', 0)
            ->assertJsonPath('data.errores_recientes', []);
    }

    /** A job that waits past its time degrades the system and shows how long it has waited. */
    public function test_a_job_that_waits_too_long_marks_the_queue_as_delayed(): void
    {
        $this->travelTo('2026-12-03 10:00:00');
        $this->queueJob(availableAt: now()->subMinutes(10)->getTimestamp());
        $this->queueJob(availableAt: now()->addHour()->getTimestamp());
        $this->superadmin();

        $this->getJson(self::ENDPOINT)
            ->assertOk()
            ->assertJsonPath('data.estado', 'degraded')
            ->assertJsonPath('data.cola.estado', 'delayed')
            ->assertJsonPath('data.cola.pendientes', 2)
            ->assertJsonPath('data.cola.espera_mas_antigua_s', 600);
    }

    /** A job that a worker is already running, or one that is due later, does not count as waiting. */
    public function test_a_job_being_worked_on_or_due_later_is_not_a_delay(): void
    {
        $this->travelTo('2026-12-03 10:00:00');
        $this->queueJob(availableAt: now()->subHour()->getTimestamp(), reservedAt: now()->subMinute()->getTimestamp());
        $this->queueJob(availableAt: now()->addMinutes(20)->getTimestamp());
        $this->superadmin();

        $this->getJson(self::ENDPOINT)
            ->assertOk()
            ->assertJsonPath('data.estado', 'ok')
            ->assertJsonPath('data.cola.estado', 'ok')
            ->assertJsonPath('data.cola.espera_mas_antigua_s', 0);
    }

    /** The failed jobs are listed newest first, with their name and only the first line of the error. */
    public function test_lists_the_failed_jobs_newest_first_with_only_the_first_line_of_the_error(): void
    {
        $this->failedJob('Src\\Inventory\\SupplierOrders\\Infrastructure\\Jobs\\SyncOrderCalendarJob', 'Google respondió 403', 'calendario');
        $this->failedJob('Src\\Inventory\\SupplierOrders\\Infrastructure\\Jobs\\OtroTrabajoJob', 'Tiempo agotado');
        $this->superadmin();

        $response = $this->getJson(self::ENDPOINT)
            ->assertOk()
            ->assertJsonPath('data.cola.fallidas', 2)
            ->assertJsonCount(2, 'data.errores_recientes')
            ->assertJsonPath('data.errores_recientes.0.trabajo', 'OtroTrabajoJob')
            ->assertJsonPath('data.errores_recientes.0.mensaje', 'Tiempo agotado')
            ->assertJsonPath('data.errores_recientes.1.trabajo', 'SyncOrderCalendarJob')
            ->assertJsonPath('data.errores_recientes.1.cola', 'calendario')
            ->assertJsonPath('data.errores_recientes.1.mensaje', 'Google respondió 403')
            ->assertJsonStructure(['data' => ['errores_recientes' => [['id', 'trabajo', 'cola', 'fallo_en', 'mensaje']]]]);

        $this->assertStringNotContainsString('#0 /var/www', $response->getContent());
        $this->assertStringNotContainsString('secreto-del-payload', $response->getContent());
    }

    /** Only the latest ten failures are listed. */
    public function test_lists_at_most_ten_failures(): void
    {
        foreach (range(1, 12) as $n) {
            $this->failedJob('Src\\Fake\\Job'.$n, 'Falla '.$n);
        }
        $this->superadmin();

        $this->getJson(self::ENDPOINT)
            ->assertOk()
            ->assertJsonPath('data.cola.fallidas', 12)
            ->assertJsonCount(10, 'data.errores_recientes')
            ->assertJsonPath('data.errores_recientes.0.mensaje', 'Falla 12');
    }

    /** A long error message is shortened. */
    public function test_a_long_error_message_is_shortened(): void
    {
        $this->failedJob('Src\\Fake\\Job', str_repeat('x', 500));
        $this->superadmin();

        $message = $this->getJson(self::ENDPOINT)->assertOk()->json('data.errores_recientes.0.mensaje');

        $this->assertIsString($message);
        $this->assertLessThanOrEqual(200, mb_strlen($message));
    }

    /** The staff of a negocio, even its administrator, cannot open the panel. */
    public function test_a_negocio_administrator_cannot_open_the_panel(): void
    {
        $negocio = NegocioModel::factory()->create();
        Sanctum::actingAs(UserModel::factory()->role(Role::Administrador)->create(['negocio_id' => $negocio->id]), Role::Administrador->abilities());

        $this->getJson(self::ENDPOINT)->assertForbidden();
    }

    /** Whoever is not logged in gets a 401. */
    public function test_a_visitor_cannot_open_the_panel(): void
    {
        $this->getJson(self::ENDPOINT)->assertUnauthorized();
    }

    /** Log in as a superadmin of the platform. */
    private function superadmin(): void
    {
        Sanctum::actingAs(UserModel::factory()->role(Role::SuperAdmin)->create(), Role::SuperAdmin->abilities());
    }

    /** Put a job in the queue. */
    private function queueJob(int $availableAt, ?int $reservedAt = null): void
    {
        DB::table('jobs')->insert([
            'queue' => 'default',
            'payload' => '{}',
            'attempts' => 0,
            'reserved_at' => $reservedAt,
            'available_at' => $availableAt,
            'created_at' => $availableAt,
        ]);
    }

    /** Record a failed job whose error has a first line and a stack trace, and whose payload holds a secret. */
    private function failedJob(string $class, string $message, string $queue = 'default'): void
    {
        DB::table('failed_jobs')->insert([
            'uuid' => Str::uuid()->toString(),
            'connection' => 'database',
            'queue' => $queue,
            'payload' => json_encode(['displayName' => $class, 'data' => ['clave' => 'secreto-del-payload']], JSON_THROW_ON_ERROR),
            'exception' => $message."\n#0 /var/www/html/vendor/laravel/framework/src/Foo.php(10): bar()\n#1 {main}",
            'failed_at' => now(),
        ]);
    }
}
