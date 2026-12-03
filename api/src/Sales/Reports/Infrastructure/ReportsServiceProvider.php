<?php

declare(strict_types=1);

namespace Src\Sales\Reports\Infrastructure;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Src\Credit\Customers\Infrastructure\Events\SaldoFiadoActualizado;
use Src\Inventory\Receipts\Infrastructure\Events\MercaderiaRecibida;
use Src\Sales\Reports\Application\Contracts\DailyClosingReader;
use Src\Sales\Reports\Application\Contracts\LiveBoardReader;
use Src\Sales\Reports\Infrastructure\Listeners\PublishFiadoBalance;
use Src\Sales\Reports\Infrastructure\Listeners\PublishReceivedGoods;
use Src\Sales\Reports\Infrastructure\Persistence\Queries\DatabaseDailyClosingReader;
use Src\Sales\Reports\Infrastructure\Persistence\Queries\DatabaseLiveBoardReader;

final class ReportsServiceProvider extends ServiceProvider
{
    /**
     * Ports of the module bound to their adapters.
     *
     * @var array<class-string, class-string>
     */
    public array $bindings = [
        DailyClosingReader::class => DatabaseDailyClosingReader::class,
        LiveBoardReader::class => DatabaseLiveBoardReader::class,
    ];

    /** Tell the live board about deliveries and about what customers owe. */
    public function boot(): void
    {
        Event::listen(MercaderiaRecibida::class, PublishReceivedGoods::class);
        Event::listen(SaldoFiadoActualizado::class, PublishFiadoBalance::class);
    }
}
