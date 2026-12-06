<?php

declare(strict_types=1);

namespace Src\Credit\Whatsapp\Infrastructure;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Kstmostofa\LaravelWhatsApp\Events\Web\MessageReceived;
use Src\Credit\Customers\Infrastructure\Events\SaldoFiadoActualizado;
use Src\Credit\Whatsapp\Application\Contracts\WhatsappCustomers;
use Src\Credit\Whatsapp\Application\Contracts\WhatsappLog;
use Src\Credit\Whatsapp\Application\Contracts\WhatsappSender;
use Src\Credit\Whatsapp\Application\UseCases\AnswerWhatsappMessage;
use Src\Credit\Whatsapp\Infrastructure\Console\VincularWhatsapp;
use Src\Credit\Whatsapp\Infrastructure\Listeners\ReceiveWhatsappWebMessage;
use Src\Credit\Whatsapp\Infrastructure\Listeners\SendFiadoNoticeByWhatsapp;
use Src\Credit\Whatsapp\Infrastructure\Persistence\DatabaseWhatsappCustomers;
use Src\Credit\Whatsapp\Infrastructure\Persistence\DatabaseWhatsappLog;
use Src\Credit\Whatsapp\Infrastructure\Whatsapp\CloudApiWhatsappSender;
use Src\Credit\Whatsapp\Infrastructure\Whatsapp\WebQrWhatsappSender;

final class WhatsappServiceProvider extends ServiceProvider
{
    /**
     * Ports of the module bound to their adapters.
     *
     * @var array<class-string, class-string>
     */
    public array $bindings = [
        WhatsappCustomers::class => DatabaseWhatsappCustomers::class,
        WhatsappLog::class => DatabaseWhatsappLog::class,
    ];

    /** How many questions a number can ask in an hour, and the way messages go out: the number linked with a QR code, or Meta. */
    public function register(): void
    {
        $this->app->when(AnswerWhatsappMessage::class)->needs('$queriesPerHour')->giveConfig('services.whatsapp.queries_per_hour');

        $this->app->bind(WhatsappSender::class, fn (): WhatsappSender => config('services.whatsapp.driver') === 'web'
            ? new WebQrWhatsappSender
            : new CloudApiWhatsappSender);
    }

    /** Queue the notice when what a customer owes changes, and answer the texts of the number linked with a QR code. */
    public function boot(): void
    {
        Event::listen(SaldoFiadoActualizado::class, SendFiadoNoticeByWhatsapp::class);
        Event::listen(MessageReceived::class, ReceiveWhatsappWebMessage::class);

        if ($this->app->runningInConsole()) {
            $this->commands([VincularWhatsapp::class]);
        }
    }
}
