<?php

declare(strict_types=1);

namespace Tests\Feature\Shared;

use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Src\Identity\Users\Domain\ValueObjects\Role;
use Src\Identity\Users\Infrastructure\Persistence\Models\UserModel;
use Src\Negocios\Profile\Infrastructure\Persistence\Models\NegocioModel;
use Tests\Support\RefreshDatabaseAsOwner;
use Tests\TestCase;

final class LogContextTest extends TestCase
{
    use RefreshDatabaseAsOwner;

    /** Once the token is accepted, the log of the request says who asked, for which negocio and for which route. */
    public function test_the_log_says_who_asked_and_for_which_negocio(): void
    {
        $negocio = NegocioModel::factory()->create();
        $cajero = UserModel::factory()->role(Role::Cajero)->create(['negocio_id' => $negocio->id]);
        $token = $cajero->createToken('Prueba', Role::Cajero->abilities())->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/ventas')->assertOk();

        $context = Log::sharedContext();
        $this->assertSame($cajero->id, $context['usuario_id'] ?? null);
        $this->assertSame($negocio->id, $context['negocio_id'] ?? null);
        $this->assertSame('cajero', $context['rol'] ?? null);
        $this->assertSame('GET', $context['metodo'] ?? null);
        $this->assertSame('api/v1/ventas', $context['ruta'] ?? null);
    }

    /** The superadmin has no negocio, so the log carries no negocio for it. */
    public function test_the_log_of_a_superadmin_has_no_negocio(): void
    {
        $superadmin = UserModel::factory()->role(Role::SuperAdmin)->create();
        $token = $superadmin->createToken('Prueba', Role::SuperAdmin->abilities())->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/plataforma/operacion')->assertOk();

        $context = Log::sharedContext();
        $this->assertSame($superadmin->id, $context['usuario_id'] ?? null);
        $this->assertArrayNotHasKey('negocio_id', $context);
        $this->assertSame('api/v1/plataforma/operacion', $context['ruta'] ?? null);
    }

    /** A job that runs out of attempts leaves an error line with its name, its queue and the message. */
    public function test_a_failed_job_is_logged_with_its_name_and_its_error(): void
    {
        Log::spy();
        $payload = json_encode(['displayName' => 'Src\\Fake\\SyncJob', 'job' => 'Fake@handle', 'data' => []], JSON_THROW_ON_ERROR);
        $job = new SyncJob($this->app, $payload, 'database', 'calendario');

        event(new JobFailed('database', $job, new RuntimeException('Google no respondió')));

        Log::shouldHaveReceived('error')->once()->withArgs(
            fn (string $message, array $context): bool => $message === 'Un trabajo de la cola falló.'
                && $context['trabajo'] === 'Src\\Fake\\SyncJob'
                && $context['cola'] === 'sync'
                && $context['error'] === 'Google no respondió',
        );
    }
}
