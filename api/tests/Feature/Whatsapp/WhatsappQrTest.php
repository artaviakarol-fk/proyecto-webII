<?php

declare(strict_types=1);

namespace Tests\Feature\Whatsapp;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Kstmostofa\LaravelWhatsApp\Events\Web\MessageReceived;
use Kstmostofa\LaravelWhatsApp\Facades\WhatsApp;
use Src\Credit\Customers\Infrastructure\Events\SaldoFiadoActualizado;
use Src\Credit\Customers\Infrastructure\Persistence\Models\CustomerModel;
use Src\Credit\Whatsapp\Application\Contracts\WhatsappSender;
use Src\Credit\Whatsapp\Application\DTOs\OutgoingContent;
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
 * Extra #35 with the number linked by a QR code: a customer writes SALDO to the number of the negocio and gets the
 * answer, and a movement of fiado sends the notice as a text. The sidecar of the package is simulated, so no test sends
 * a message to a real number.
 */
final class WhatsappQrTest extends TestCase
{
    use RefreshDatabaseAsOwner, ScopesQueriesToNegocio;

    private NegocioModel $negocio;

    private UserModel $cashier;

    private CustomerModel $maria;

    /** A negocio with a customer who owes 12 500, the QR driver on and the sidecar simulated. */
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
            'services.whatsapp.driver' => 'web',
            'services.whatsapp.session' => 'main',
            'services.whatsapp.negocio_id' => $this->negocio->id,
            'services.whatsapp.queries_per_hour' => 10,
        ]);
    }

    /** With the QR driver the messages go out through the sidecar. */
    public function test_the_qr_driver_uses_the_sidecar(): void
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

    /** A number that is not a customer gets the generic answer. */
    public function test_an_unknown_number_gets_the_generic_answer(): void
    {
        $this->receive('SALDO', from: '50670000000@c.us');

        $this->runQueuedJobs();

        WhatsApp::assertSentTo('50670000000@c.us', fn ($message): bool => str_contains((string) $message->body, 'No encontramos este número')
            && ! str_contains((string) $message->body, 'María'));
    }

    /** The same message that arrives twice is answered once. */
    public function test_a_message_delivered_twice_is_answered_once(): void
    {
        $this->receive('SALDO');
        $this->receive('SALDO');

        $this->runQueuedJobs();

        WhatsApp::assertSentCount(1);
    }

    /** Groups, the messages the number sent itself, media and other drivers are not answered. */
    public function test_only_the_texts_of_a_person_are_answered(): void
    {
        $this->receive('SALDO', from: '120363000000000000@g.us');
        $this->receive('SALDO', fromMe: true);
        $this->receive('SALDO', type: 'image');
        $this->receive('   ');
        config(['services.whatsapp.driver' => 'cloud']);
        $this->receive('SALDO');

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

    /** The notice is written from its values, in order. */
    public function test_the_notice_text_has_its_four_values(): void
    {
        $this->assertSame(
            'Hola Ana, registramos un abono por ₡2 500. Su saldo pendiente es ₡10 000.',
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
}
