<?php

declare(strict_types=1);

namespace Tests\Feature\Whatsapp;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Kstmostofa\LaravelWhatsApp\Client\CloudClient;
use Kstmostofa\LaravelWhatsApp\Exceptions\CloudApiException;
use RuntimeException;
use Src\Credit\Customers\Infrastructure\Events\SaldoFiadoActualizado;
use Src\Credit\Customers\Infrastructure\Persistence\Models\CustomerModel;
use Src\Credit\Whatsapp\Application\Contracts\WhatsappLog;
use Src\Credit\Whatsapp\Application\DTOs\OutgoingMessage;
use Src\Credit\Whatsapp\Application\UseCases\SendWhatsappMessage;
use Src\Credit\Whatsapp\Infrastructure\Jobs\EnviarWhatsApp;
use Src\Identity\Users\Domain\ValueObjects\Role;
use Src\Identity\Users\Infrastructure\Persistence\Models\UserModel;
use Src\Inventory\Products\Infrastructure\Persistence\Models\ProductModel;
use Src\Negocios\Profile\Infrastructure\Persistence\Models\NegocioModel;
use Src\Shared\Infrastructure\Tenancy\NegocioTransaction;
use Tests\Support\Factories\SaleFactory;
use Tests\Support\FakeCloudClient;
use Tests\Support\RefreshDatabaseAsOwner;
use Tests\Support\Shared\ScopesQueriesToNegocio;
use Tests\TestCase;

/**
 * Extra #35: a customer with fiado writes SALDO or AYUDA to the WhatsApp number of the negocio and, when a payment or a
 * sale on credit is recorded, gets an automatic notice. Meta is simulated and the customers are fictitious: no test
 * sends a message to a real number.
 */
final class WhatsappTest extends TestCase
{
    use RefreshDatabaseAsOwner, ScopesQueriesToNegocio;

    private const string SECRET = 'secreto-de-prueba';

    private const string VERIFY_TOKEN = 'palabra-acordada';

    private NegocioModel $negocio;

    private UserModel $cashier;

    private FakeCloudClient $meta;

    private CustomerModel $maria;

    /** A negocio with its cashier, a customer who owes 12 500 and WhatsApp configured with the test values. */
    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->meta = new FakeCloudClient;
        $this->app->instance(CloudClient::class, $this->meta);

        $this->negocio = NegocioModel::factory()->create();
        $this->cashier = UserModel::factory()->role(Role::Cajero)->create(['negocio_id' => $this->negocio->id]);
        $this->maria = CustomerModel::factory()->create(['negocio_id' => $this->negocio->id, 'nombre' => 'Doña María Prueba', 'telefono' => '8357-0716']);
        $this->owe($this->maria, '12500.00');

        config([
            'services.whatsapp.token' => 'token-de-prueba',
            'services.whatsapp.app_secret' => self::SECRET,
            'services.whatsapp.verify_token' => self::VERIFY_TOKEN,
            'services.whatsapp.phone_number_id' => '1467950019741243',
            'services.whatsapp.negocio_id' => $this->negocio->id,
            'services.whatsapp.queries_per_hour' => 10,
        ]);
    }

    /** Meta confirms the address with the agreed word and gets its challenge back. */
    public function test_meta_confirms_the_webhook_with_the_agreed_word(): void
    {
        $this->get('/api/v1/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token='.self::VERIFY_TOKEN.'&hub.challenge=98765')
            ->assertOk()
            ->assertSee('98765', false);
    }

    /** Another word, or none, gets no challenge. */
    public function test_a_wrong_word_is_not_confirmed(): void
    {
        $this->get('/api/v1/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=otra&hub.challenge=98765')->assertForbidden();
        $this->get('/api/v1/webhooks/whatsapp?hub.mode=subscribe&hub.challenge=98765')->assertForbidden();
    }

    /** A notification without the signature of Meta, or with a wrong one, is rejected and leaves nothing behind. */
    public function test_a_notification_that_is_not_signed_by_meta_is_rejected(): void
    {
        $body = $this->payload([['id' => 'wamid.A1', 'from' => '50683570716', 'text' => 'SALDO']]);

        $this->call('POST', '/api/v1/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body)->assertUnauthorized();
        $this->deliver($body, 'otro-secreto')->assertUnauthorized();

        Queue::assertNothingPushed();
        $this->assertSame(0, $this->logCount());
    }

    /** Without the secret of the app configured, nothing is accepted, not even a signature made with an empty secret. */
    public function test_nothing_is_accepted_without_the_secret(): void
    {
        config(['services.whatsapp.app_secret' => '']);

        $this->deliver($this->payload([['id' => 'wamid.A2', 'from' => '50683570716', 'text' => 'SALDO']]), '')->assertUnauthorized();

        Queue::assertNothingPushed();
    }

    /** SALDO answers what the customer owes, and only that. */
    public function test_saldo_answers_the_amount_owed(): void
    {
        $this->deliver($this->payload([['id' => 'wamid.B1', 'from' => '50683570716', 'text' => 'Saldo']]))->assertNoContent();

        $this->runQueuedJobs();

        $this->assertMetaSent(fn (array $request): bool => str_contains((string) $request['text']['body'], 'Doña María Prueba')
            && str_contains((string) $request['text']['body'], '₡12 500')
            && ! str_contains(mb_strtolower((string) $request['text']['body']), 'límite')
            && $request['to'] === '50683570716');
        $this->assertSame(['entrante:saldo:recibido', 'saliente:saldo:enviado'], $this->logSummary());
    }

    /** AYUDA lists the keywords, and so does anything else a customer writes. */
    public function test_ayuda_lists_the_keywords(): void
    {
        $this->deliver($this->payload([['id' => 'wamid.C1', 'from' => '50683570716', 'text' => 'AYUDA']]))->assertNoContent();
        $this->deliver($this->payload([['id' => 'wamid.C2', 'from' => '50683570716', 'text' => 'hola buenas']]))->assertNoContent();

        $this->runQueuedJobs();

        $this->assertCount(2, $this->meta->sent);
        $this->assertMetaSent(fn (array $request): bool => str_contains((string) $request['text']['body'], 'SALDO') && str_contains((string) $request['text']['body'], 'AYUDA'));
    }

    /** A number that is not registered gets a generic answer that says nothing of any customer. */
    public function test_an_unregistered_number_gets_a_generic_answer(): void
    {
        $this->deliver($this->payload([['id' => 'wamid.D1', 'from' => '50670000000', 'text' => 'SALDO']]))->assertNoContent();

        $this->runQueuedJobs();

        $this->assertMetaSent(function (array $request): bool {
            $text = (string) $request['text']['body'];

            return $request['to'] === '50670000000'
                && ! str_contains($text, 'María')
                && ! str_contains($text, '₡')
                && str_contains($text, 'No encontramos este número');
        });
        $this->assertSame(['entrante:desconocido:recibido', 'saliente:desconocido:enviado'], $this->logSummary());
    }

    /** A customer that was deactivated is treated as an unknown number. */
    public function test_an_inactive_customer_is_treated_as_unknown(): void
    {
        $this->scopeQueriesTo($this->negocio->id);
        DB::table('clientes')->where('id', $this->maria->id)->update(['activo' => false]);

        $this->deliver($this->payload([['id' => 'wamid.E1', 'from' => '50683570716', 'text' => 'SALDO']]))->assertNoContent();

        $this->assertSame(['entrante:desconocido:recibido'], array_slice($this->logSummary(), 0, 1));
    }

    /** Each customer sees only their own balance. */
    public function test_each_customer_sees_only_their_own_balance(): void
    {
        $jose = CustomerModel::factory()->create(['negocio_id' => $this->negocio->id, 'nombre' => 'Don José Prueba', 'telefono' => '8999-1111']);
        $this->owe($jose, '4300.00');

        $this->deliver($this->payload([['id' => 'wamid.F1', 'from' => '50689991111', 'text' => 'SALDO']]))->assertNoContent();
        $this->runQueuedJobs();

        $this->assertMetaSent(fn (array $request): bool => str_contains((string) $request['text']['body'], 'Don José Prueba')
            && str_contains((string) $request['text']['body'], '₡4 300')
            && ! str_contains((string) $request['text']['body'], '12 500')
            && ! str_contains((string) $request['text']['body'], 'María'));
    }

    /** The answer cannot change anything: the balance is the same after asking, and the number only reads. */
    public function test_asking_does_not_change_the_balance(): void
    {
        $this->deliver($this->payload([['id' => 'wamid.G1', 'from' => '50683570716', 'text' => 'SALDO']]))->assertNoContent();
        $this->runQueuedJobs();

        $this->scopeQueriesTo($this->negocio->id);
        $this->assertSame('12500.00', (string) DB::table('clientes')->where('id', $this->maria->id)->value('saldo_actual'));
    }

    /** Meta may deliver the same message twice: it is answered once. */
    public function test_a_message_delivered_twice_is_answered_once(): void
    {
        $body = $this->payload([['id' => 'wamid.H1', 'from' => '50683570716', 'text' => 'SALDO']]);

        $this->deliver($body)->assertNoContent();
        $this->deliver($body)->assertNoContent();

        Queue::assertPushed(EnviarWhatsApp::class, 1);
        $this->assertSame(1, $this->logCount('entrante'));
    }

    /** A number that asks too much in an hour is not answered any more. */
    public function test_a_number_that_asks_too_much_is_not_answered(): void
    {
        config(['services.whatsapp.queries_per_hour' => 2]);

        foreach (['wamid.I1', 'wamid.I2', 'wamid.I3', 'wamid.I4'] as $id) {
            $this->deliver($this->payload([['id' => $id, 'from' => '50683570716', 'text' => 'SALDO']]))->assertNoContent();
        }

        Queue::assertPushed(EnviarWhatsApp::class, 2);
        $this->assertSame(2, $this->logCount('entrante', 'ignorado'));

        // Another number is not affected by it.
        $this->deliver($this->payload([['id' => 'wamid.I5', 'from' => '50670000000', 'text' => 'SALDO']]))->assertNoContent();
        Queue::assertPushed(EnviarWhatsApp::class, 3);
    }

    /** A notification that is not a text of a customer (a read receipt, a photo) is accepted and ignored. */
    public function test_what_is_not_a_text_is_ignored(): void
    {
        $body = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['value' => [
            'statuses' => [['id' => 'wamid.X', 'status' => 'delivered']],
            'messages' => [['id' => 'wamid.J1', 'from' => '50683570716', 'type' => 'image']],
        ]]]]]], JSON_THROW_ON_ERROR);

        $this->deliver($body)->assertNoContent();

        Queue::assertNothingPushed();
        $this->assertSame(0, $this->logCount());
    }

    /** A payment or a sale on credit sends the automatic notice with the amount of the movement and the new balance. */
    public function test_a_movement_sends_the_automatic_notice(): void
    {
        event(new SaldoFiadoActualizado($this->negocio->id, $this->maria->id, '12500.00'));

        Queue::assertPushed(EnviarWhatsApp::class, fn (EnviarWhatsApp $job): bool => $job->notice !== null && $job->notice->kind === 'cargo');
        $this->runQueuedJobs();

        $this->assertMetaSent(fn (array $request): bool => $request['type'] === 'template'
            && $request['to'] === '50683570716'
            && $request['template']['name'] === 'aviso_saldo'
            && array_column($request['template']['components'][0]['parameters'], 'text') === ['Doña María Prueba', 'una compra a fiado', '₡12 500', '₡12 500']);
        $this->assertSame(['saliente:aviso:enviado'], $this->logSummary());
    }

    /** An abono says so, and the notice carries what is left to pay. */
    public function test_an_abono_notice_carries_the_new_balance(): void
    {
        $this->pay($this->maria, '2500.00');

        event(new SaldoFiadoActualizado($this->negocio->id, $this->maria->id, '10000.00'));
        $this->runQueuedJobs();

        $this->assertMetaSent(fn (array $request): bool => array_column($request['template']['components'][0]['parameters'] ?? [], 'text') === ['Doña María Prueba', 'un abono', '₡2 500', '₡10 000']);
    }

    /** No notice goes out for a customer without a number, or for a negocio that WhatsApp does not serve. */
    public function test_no_notice_without_a_number_or_for_another_negocio(): void
    {
        $withoutPhone = CustomerModel::factory()->create(['negocio_id' => $this->negocio->id, 'telefono' => null]);
        $this->owe($withoutPhone, '1000.00');
        event(new SaldoFiadoActualizado($this->negocio->id, $withoutPhone->id, '1000.00'));

        $other = NegocioModel::factory()->create();
        $stranger = CustomerModel::factory()->create(['negocio_id' => $other->id, 'telefono' => '8777-2222']);
        event(new SaldoFiadoActualizado($other->id, $stranger->id, '1000.00'));

        Queue::assertNothingPushed();
    }

    /** When WhatsApp fails the operation of the cash register is not affected: the event does not fail. */
    public function test_a_failure_of_the_notice_does_not_break_the_operation(): void
    {
        $this->app->bind(WhatsappLog::class, fn (): WhatsappLog => new class implements WhatsappLog
        {
            public function recordIncoming(string $negocioId, string $whatsappId, string $phone, ?string $customerId, string $type, string $status): bool
            {
                throw new RuntimeException('Sin base de datos.');
            }

            public function incomingSince(string $phone, \DateTimeImmutable $since): int
            {
                throw new RuntimeException('Sin base de datos.');
            }

            public function queueOutgoing(string $negocioId, ?string $customerId, string $phone, string $type): string
            {
                throw new RuntimeException('Sin base de datos.');
            }

            public function find(string $messageId): ?OutgoingMessage
            {
                throw new RuntimeException('Sin base de datos.');
            }

            public function markSent(string $messageId, string $whatsappId): void {}

            public function markFailed(string $messageId, string $error): void {}
        });

        event(new SaldoFiadoActualizado($this->negocio->id, $this->maria->id, '12500.00'));

        Queue::assertNothingPushed();
        $this->assertTrue(true);
    }

    /** When Meta refuses, the job fails so the queue tries again; once it gives up, the log keeps the reason. */
    public function test_a_refusal_of_meta_is_retried_and_then_logged(): void
    {
        $this->meta->refusal = new CloudApiException('Business Account locked', 403, ['code' => 131031, 'message' => 'Business Account locked']);

        event(new SaldoFiadoActualizado($this->negocio->id, $this->maria->id, '12500.00'));
        $job = $this->pushed();

        $exception = $this->failureOf($job);
        $this->assertStringContainsString('131031', $exception->getMessage());
        $job->failed($exception);

        $this->assertSame(5, $job->tries);
        $this->assertSame(['saliente:aviso:fallido'], $this->logSummary());
        $this->assertStringContainsString('131031', (string) DB::table('mensajes_whatsapp')->value('error'));
    }

    /** A message that already left is not sent again when the queue runs its job twice. */
    public function test_a_message_is_sent_only_once(): void
    {
        $this->deliver($this->payload([['id' => 'wamid.K1', 'from' => '50683570716', 'text' => 'SALDO']]))->assertNoContent();
        $job = $this->pushed();

        $job->handle(app(NegocioTransaction::class), app(SendWhatsappMessage::class));
        $job->handle(app(NegocioTransaction::class), app(SendWhatsappMessage::class));

        $this->assertCount(1, $this->meta->sent);
    }

    /** Without the token of Meta nothing is sent, and the log shows why. */
    public function test_without_the_token_the_message_fails_with_a_reason(): void
    {
        config(['services.whatsapp.token' => '']);

        $this->deliver($this->payload([['id' => 'wamid.L1', 'from' => '50683570716', 'text' => 'SALDO']]))->assertNoContent();
        $job = $this->pushed();

        $job->failed($this->failureOf($job));

        $this->assertSame([], $this->meta->sent);
        $this->assertStringContainsString('WHATSAPP_TOKEN', (string) DB::table('mensajes_whatsapp')->where('direccion', 'saliente')->value('error'));
    }

    /**
     * The body of a notification of Meta with some texts.
     *
     * @param  list<array{id: string, from: string, text: string}>  $texts
     */
    private function payload(array $texts): string
    {
        return json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => '1875301206816810', 'changes' => [['field' => 'messages', 'value' => [
            'messaging_product' => 'whatsapp',
            'metadata' => ['display_phone_number' => '15551832891', 'phone_number_id' => '1467950019741243'],
            'messages' => array_map(fn (array $text): array => ['id' => $text['id'], 'from' => $text['from'], 'type' => 'text', 'text' => ['body' => $text['text']]], $texts),
        ]]]]]], JSON_THROW_ON_ERROR);
    }

    /** Post a notification with the signature that Meta makes with the secret of the app. */
    private function deliver(string $body, string $secret = self::SECRET): TestResponse
    {
        $signature = 'sha256='.hash_hmac('sha256', $body, $secret);

        return $this->call('POST', '/api/v1/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => $signature], $body);
    }

    /** The last job that was pushed to the queue. */
    private function pushed(): EnviarWhatsApp
    {
        $jobs = Queue::pushed(EnviarWhatsApp::class);
        $this->assertNotEmpty($jobs->all(), 'No message was queued.');

        $job = $jobs->last();
        $this->assertInstanceOf(EnviarWhatsApp::class, $job);

        return $job;
    }

    /**
     * Assert that a message with this body went to Meta.
     *
     * @param  callable(array<string, mixed>): bool  $matches
     */
    private function assertMetaSent(callable $matches): void
    {
        $this->assertNotEmpty(array_filter($this->meta->sent, $matches), 'No message that matches went to Meta.');
    }

    /** Run the job and answer what it throws; it fails the test when the job does not fail. */
    private function failureOf(EnviarWhatsApp $job): RuntimeException
    {
        $failure = null;

        try {
            $job->handle(app(NegocioTransaction::class), app(SendWhatsappMessage::class));
        } catch (RuntimeException $exception) {
            $failure = $exception;
        }

        $this->assertInstanceOf(RuntimeException::class, $failure, 'The job had to fail so the queue tries again.');

        return $failure;
    }

    /** Run, as the worker would, every message that is waiting in the queue. */
    private function runQueuedJobs(): void
    {
        foreach (Queue::pushed(EnviarWhatsApp::class) as $job) {
            $job->handle(app(NegocioTransaction::class), app(SendWhatsappMessage::class));
        }
    }

    /**
     * What the log holds as "direction:type:state", in order.
     *
     * @return list<string>
     */
    private function logSummary(): array
    {
        $this->scopeQueriesTo($this->negocio->id);

        return DB::table('mensajes_whatsapp')->orderBy('direccion')->orderBy('created_at')->orderBy('id')->get()
            ->map(fn (object $row): string => "{$row->direccion}:{$row->tipo}:{$row->estado}")
            ->all();
    }

    /** How many messages the log holds, of a direction and a state when given. */
    private function logCount(?string $direction = null, ?string $status = null): int
    {
        $this->scopeQueriesTo($this->negocio->id);

        return DB::table('mensajes_whatsapp')
            ->when($direction !== null, fn ($query) => $query->where('direccion', $direction))
            ->when($status !== null, fn ($query) => $query->where('estado', $status))
            ->count();
    }

    /** Charge an amount to the customer, as a sale on fiado does. */
    private function owe(CustomerModel $customer, string $amount): void
    {
        $product = ProductModel::factory()->create(['negocio_id' => $this->negocio->id]);
        $sale = SaleFactory::new()->for($this->negocio, $this->cashier)->line($product, 1)->create();
        $this->scopeQueriesTo($this->negocio->id);

        DB::table('movimientos_fiado')->insert([
            'id' => (string) Str::uuid7(),
            'negocio_id' => $this->negocio->id,
            'cliente_id' => $customer->id,
            'usuario_id' => $this->cashier->id,
            'tipo' => 'cargo',
            'monto' => $amount,
            'venta_id' => $sale,
            'created_at' => CarbonImmutable::now()->subDay(),
        ]);
    }

    /** Take an amount from what the customer owes with an abono: first the abono, then its movement. */
    private function pay(CustomerModel $customer, string $amount): void
    {
        $this->scopeQueriesTo($this->negocio->id);
        $before = (string) DB::table('clientes')->where('id', $customer->id)->value('saldo_actual');
        $abono = (string) Str::uuid7();

        DB::table('abonos')->insert([
            'id' => $abono,
            'negocio_id' => $this->negocio->id,
            'cliente_id' => $customer->id,
            'monto' => $amount,
            'saldo_anterior' => $before,
            'saldo_restante' => number_format((float) $before - (float) $amount, 2, '.', ''),
            'usuario_id' => $this->cashier->id,
        ]);
        DB::table('movimientos_fiado')->insert([
            'id' => (string) Str::uuid7(),
            'negocio_id' => $this->negocio->id,
            'cliente_id' => $customer->id,
            'usuario_id' => $this->cashier->id,
            'tipo' => 'abono',
            'monto' => $amount,
            'abono_id' => $abono,
        ]);
    }
}
