<?php

declare(strict_types=1);

namespace Tests\Feature\Whatsapp;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Kstmostofa\LaravelWhatsApp\Client\CloudClient;
use Kstmostofa\LaravelWhatsApp\Events\Web\MessageReceived;
use Kstmostofa\LaravelWhatsApp\Facades\WhatsApp;
use Kstmostofa\LaravelWhatsApp\Testing\WhatsAppFake;
use Kstmostofa\LaravelWhatsApp\Web\WebClient;
use RuntimeException;
use Src\Credit\Customers\Infrastructure\Events\SaldoFiadoActualizado;
use Src\Credit\Customers\Infrastructure\Persistence\Models\CustomerModel;
use Src\Credit\Whatsapp\Application\Contracts\WhatsappLog;
use Src\Credit\Whatsapp\Application\Contracts\WhatsappSender;
use Src\Credit\Whatsapp\Application\DTOs\OutgoingContent;
use Src\Credit\Whatsapp\Application\DTOs\OutgoingMessage;
use Src\Credit\Whatsapp\Application\Support\WhatsappTexts;
use Src\Credit\Whatsapp\Application\UseCases\SendWhatsappMessage;
use Src\Credit\Whatsapp\Infrastructure\Jobs\EnviarWhatsApp;
use Src\Credit\Whatsapp\Infrastructure\Listeners\ReceiveWhatsappWebMessage;
use Src\Credit\Whatsapp\Infrastructure\Whatsapp\WebQrWhatsappSender;
use Src\Identity\Users\Domain\ValueObjects\Role;
use Src\Identity\Users\Infrastructure\Persistence\Models\UserModel;
use Src\Inventory\Products\Infrastructure\Persistence\Models\ProductModel;
use Src\Negocios\Profile\Infrastructure\Persistence\Models\NegocioModel;
use Src\Shared\Infrastructure\Tenancy\NegocioTransaction;
use Tests\Support\Factories\SaleFactory;
use Tests\Support\RefreshDatabaseAsOwner;
use Tests\Support\Shared\ScopesQueriesToNegocio;
use Tests\TestCase;

/**
 * Extra #35: a customer with fiado writes SALDO or AYUDA to the number of the negocio, linked with a QR code, and gets
 * the answer; when a payment or a sale on credit is recorded, the notice goes out as a text. The sidecar of the package
 * is simulated and the customers are fictitious: no test sends a message to a real number.
 */
final class WhatsappTest extends TestCase
{
    use RefreshDatabaseAsOwner, ScopesQueriesToNegocio;

    private NegocioModel $negocio;

    private UserModel $cashier;

    private CustomerModel $maria;

    /** A negocio with a customer who owes 12 500, the number linked with a QR code simulated. */
    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        WhatsApp::fake();

        $this->negocio = NegocioModel::factory()->create();
        $this->cashier = UserModel::factory()->role(Role::Cajero)->create(['negocio_id' => $this->negocio->id]);
        $this->maria = CustomerModel::factory()->create(['negocio_id' => $this->negocio->id, 'nombre' => 'Doña María Prueba', 'telefono' => '8522-0300']);
        $this->owe($this->maria, '12500.00');

        config([
            'services.whatsapp.session' => 'main',
            'services.whatsapp.negocio_id' => $this->negocio->id,
            'services.whatsapp.queries_per_hour' => 10,
        ]);
    }

    /** The messages go out through the sidecar of the number linked with a QR code. */
    public function test_the_messages_go_out_through_the_sidecar(): void
    {
        $this->assertInstanceOf(WebQrWhatsappSender::class, app(WhatsappSender::class));
    }

    /** A customer writes SALDO and the answer goes back to the same number, with what they owe and nothing else. */
    public function test_saldo_is_answered_through_the_sidecar(): void
    {
        $this->receive('SALDO');

        $this->runQueuedJobs();

        WhatsApp::assertSentTo('50685220300@c.us', fn ($message): bool => $message->isWeb()
            && str_contains((string) $message->body, 'Doña María Prueba')
            && str_contains((string) $message->body, '₡12 500'));
    }

    /** A number that is not a customer is not answered. */
    public function test_an_unknown_number_is_not_answered(): void
    {
        $this->receive('SALDO', from: '50670000000@c.us');

        $this->runQueuedJobs();

        WhatsApp::assertNothingSent();
    }

    /** AYUDA lists the keywords, and so does anything else a customer writes. */
    public function test_ayuda_lists_the_keywords(): void
    {
        $this->receive('AYUDA');
        $this->receive('hola buenas');

        $this->runQueuedJobs();

        WhatsApp::assertSentCount(2);
        WhatsApp::assertSent(fn ($message): bool => str_contains((string) $message->body, 'SALDO') && str_contains((string) $message->body, 'AYUDA'));
    }

    /** A customer that was deactivated is treated as an unknown number. */
    public function test_an_inactive_customer_is_treated_as_unknown(): void
    {
        $this->scopeQueriesTo($this->negocio->id);
        DB::table('clientes')->where('id', $this->maria->id)->update(['activo' => false]);

        $this->receive('SALDO');
        $this->runQueuedJobs();

        WhatsApp::assertNothingSent();
        $this->assertSame(['entrante:desconocido:ignorado'], $this->logSummary());
    }

    /** Each customer sees only their own balance. */
    public function test_each_customer_sees_only_their_own_balance(): void
    {
        $jose = CustomerModel::factory()->create(['negocio_id' => $this->negocio->id, 'nombre' => 'Don José Prueba', 'telefono' => '8999-1111']);
        $this->owe($jose, '4300.00');

        $this->receive('SALDO', from: '50689991111@c.us');
        $this->runQueuedJobs();

        WhatsApp::assertSentTo('50689991111@c.us', fn ($message): bool => str_contains((string) $message->body, 'Don José Prueba')
            && str_contains((string) $message->body, '₡4 300')
            && ! str_contains((string) $message->body, '12 500')
            && ! str_contains((string) $message->body, 'María'));
    }

    /** The answer cannot change anything: the balance is the same after asking. */
    public function test_asking_does_not_change_the_balance(): void
    {
        $this->receive('SALDO');
        $this->runQueuedJobs();

        $this->scopeQueriesTo($this->negocio->id);
        $this->assertSame('12500.00', (string) DB::table('clientes')->where('id', $this->maria->id)->value('saldo_actual'));
        $this->assertSame(['entrante:saldo:recibido', 'saliente:saldo:enviado'], $this->logSummary());
    }

    /** A number that asks too much in an hour is not answered any more. */
    public function test_a_number_that_asks_too_much_is_not_answered(): void
    {
        config(['services.whatsapp.queries_per_hour' => 2]);

        foreach (['SALDO', 'SALDO 2', 'SALDO 3', 'SALDO 4'] as $text) {
            $this->receive($text);
        }

        Queue::assertPushed(EnviarWhatsApp::class, 2);
        $this->assertSame(2, $this->logCount('entrante', 'ignorado'));
    }

    /** WhatsApp may hide the number behind an internal id (@lid): the contact of the session tells the real one. */
    public function test_a_hidden_number_is_found_through_its_contact(): void
    {
        $fake = new class extends WhatsAppFake
        {
            protected function defaultResponse(string $backend, string $method, string $path): array
            {
                return str_contains($path, 'lid')
                    ? ['id' => ['user' => '50685220300', 'server' => 'c.us']]
                    : parent::defaultResponse($backend, $method, $path);
            }
        };
        WhatsApp::swap($fake);
        app()->instance(CloudClient::class, $fake);
        app()->instance(WebClient::class, $fake->webClient());

        $this->receive('SALDO', from: '109694186180684@lid');
        $this->runQueuedJobs();

        WhatsApp::assertSentTo('50685220300@c.us', fn ($message): bool => str_contains((string) $message->body, '₡12 500'));
    }

    /** A hidden number that the contact cannot tell is not answered. */
    public function test_a_hidden_number_without_contact_is_not_answered(): void
    {
        $this->receive('SALDO', from: '109694186180684@lid');

        Queue::assertNothingPushed();
        $this->assertSame(0, $this->logCount());
    }

    /** The same message that arrives twice is answered once. */
    public function test_a_message_delivered_twice_is_answered_once(): void
    {
        $this->receive('SALDO');
        $this->receive('SALDO');

        $this->runQueuedJobs();

        WhatsApp::assertSentCount(1);
        $this->assertSame(1, $this->logCount('entrante'));
    }

    /** Groups, the messages the number sent itself, media and empty texts are not answered. */
    public function test_only_the_texts_of_a_person_are_answered(): void
    {
        $this->receive('SALDO', from: '120363000000000000@g.us');
        $this->receive('SALDO', fromMe: true);
        $this->receive('SALDO', type: 'image');
        $this->receive('   ');

        Queue::assertNothingPushed();
    }

    /** A movement sends the notice as a plain text, with the words of the template. */
    public function test_a_movement_sends_the_notice_as_a_text(): void
    {
        event(new SaldoFiadoActualizado($this->negocio->id, $this->maria->id, '12500.00'));

        Queue::assertPushed(EnviarWhatsApp::class);
        $this->runQueuedJobs();

        WhatsApp::assertSentTo('50685220300@c.us', fn ($message): bool => $message->body === WhatsappTexts::notice(['Doña María Prueba', 'una compra a fiado', '₡12 500', '₡12 500']));
    }

    /** An abono says so, and the notice carries what is left to pay. */
    public function test_an_abono_notice_carries_the_new_balance(): void
    {
        $this->pay($this->maria, '2500.00');

        event(new SaldoFiadoActualizado($this->negocio->id, $this->maria->id, '10000.00'));
        $this->runQueuedJobs();

        WhatsApp::assertSentTo('50685220300@c.us', fn ($message): bool => $message->body === WhatsappTexts::notice(['Doña María Prueba', 'un abono', '₡2 500', '₡10 000']));
        $this->assertSame(['saliente:aviso:enviado'], $this->logSummary());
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

    /** When the queue gives up, the log keeps the message as failed with its reason. */
    public function test_a_message_that_cannot_be_sent_is_logged_as_failed(): void
    {
        event(new SaldoFiadoActualizado($this->negocio->id, $this->maria->id, '12500.00'));
        $job = $this->pushed();

        $job->failed(new RuntimeException('WhatsApp (QR) no pudo enviar: sidecar caído'));

        $this->assertSame(5, $job->tries);
        $this->assertSame(['saliente:aviso:fallido'], $this->logSummary());
        $this->assertStringContainsString('sidecar caído', (string) DB::table('mensajes_whatsapp')->value('error'));
    }

    /** A message that already left is not sent again when the queue runs its job twice. */
    public function test_a_message_is_sent_only_once(): void
    {
        $this->receive('SALDO');
        $job = $this->pushed();

        $job->handle(app(NegocioTransaction::class), app(SendWhatsappMessage::class));
        $job->handle(app(NegocioTransaction::class), app(SendWhatsappMessage::class));

        WhatsApp::assertSentCount(1);
    }

    /** The notice is written from its values, in order. */
    public function test_the_notice_text_has_its_four_values(): void
    {
        $this->assertSame(
            "Hola, Ana. Minisúper Teresita le informa que registramos un abono por ₡2 500.\n\nSu saldo pendiente es de ₡10 000.\n\n¡Gracias por su preferencia!",
            WhatsappTexts::notice(['Ana', 'un abono', '₡2 500', '₡10 000']),
        );
    }

    /** A text goes to the chat of a number given with or without the country code. */
    public function test_the_sender_writes_to_the_chat_of_the_number(): void
    {
        $sender = new WebQrWhatsappSender;

        $this->assertNotSame('', $sender->send('8522-0300', OutgoingContent::text('Hola')));

        WhatsApp::assertSentTo('50685220300@c.us', fn ($message): bool => $message->body === 'Hola');
    }

    /** The package announces the messages and the system listens to them. */
    public function test_the_system_listens_to_the_messages_of_the_package(): void
    {
        $this->assertTrue(app('events')->hasListeners(MessageReceived::class));
    }

    /** Hand the listener a message as the package announces it. */
    private function receive(string $text, string $from = '50685220300@c.us', bool $fromMe = false, string $type = 'chat'): void
    {
        $event = new MessageReceived('main', ['message' => [
            'id' => 'true_'.md5($from.'|'.$text),
            'from' => $from,
            'to' => '50683570716@c.us',
            'body' => $text,
            'type' => $type,
            'fromMe' => $fromMe,
        ]]);

        app(ReceiveWhatsappWebMessage::class)->handle($event);
    }

    /** Run, as the worker would, every message that is waiting in the queue. */
    private function runQueuedJobs(): void
    {
        foreach (Queue::pushed(EnviarWhatsApp::class) as $job) {
            $job->handle(app(NegocioTransaction::class), app(SendWhatsappMessage::class));
        }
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
