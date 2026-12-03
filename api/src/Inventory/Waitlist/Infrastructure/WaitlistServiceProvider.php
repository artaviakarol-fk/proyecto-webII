<?php

declare(strict_types=1);

namespace Src\Inventory\Waitlist\Infrastructure;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Src\Inventory\Receipts\Infrastructure\Events\MercaderiaRecibida;
use Src\Inventory\Waitlist\Application\Contracts\OfferDeadlines;
use Src\Inventory\Waitlist\Application\Contracts\WaitlistReader;
use Src\Inventory\Waitlist\Application\Contracts\WaitlistUnits;
use Src\Inventory\Waitlist\Domain\Contracts\WaitlistRepository;
use Src\Inventory\Waitlist\Infrastructure\Inventory\InventoryWaitlistUnits;
use Src\Inventory\Waitlist\Infrastructure\Listeners\OfferReceivedGoodsToWaitlist;
use Src\Inventory\Waitlist\Infrastructure\Persistence\DatabaseWaitlist;
use Src\Inventory\Waitlist\Infrastructure\Queue\QueuedOfferDeadlines;

final class WaitlistServiceProvider extends ServiceProvider
{
    /**
     * Ports of the module bound to their adapters.
     *
     * @var array<class-string, class-string>
     */
    public array $bindings = [
        WaitlistRepository::class => DatabaseWaitlist::class,
        WaitlistReader::class => DatabaseWaitlist::class,
        WaitlistUnits::class => InventoryWaitlistUnits::class,
        OfferDeadlines::class => QueuedOfferDeadlines::class,
    ];

    /** Offer the units of every delivery to the lines first. */
    public function boot(): void
    {
        Event::listen(MercaderiaRecibida::class, OfferReceivedGoodsToWaitlist::class);
    }
}
