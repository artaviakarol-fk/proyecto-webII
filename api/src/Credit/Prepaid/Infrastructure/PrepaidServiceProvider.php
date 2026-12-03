<?php

declare(strict_types=1);

namespace Src\Credit\Prepaid\Infrastructure;

use Illuminate\Support\ServiceProvider;
use Src\Credit\Prepaid\Application\Contracts\PrepaidCustomers;
use Src\Credit\Prepaid\Application\Contracts\PrepaidMovementReader;
use Src\Credit\Prepaid\Domain\Contracts\PrepaidLedger;
use Src\Credit\Prepaid\Infrastructure\Persistence\Ledger\DatabasePrepaidLedger;
use Src\Credit\Prepaid\Infrastructure\Persistence\Queries\DatabasePrepaidCustomers;
use Src\Credit\Prepaid\Infrastructure\Persistence\Queries\DatabasePrepaidMovementReader;

final class PrepaidServiceProvider extends ServiceProvider
{
    /**
     * Ports of the module bound to their adapters.
     *
     * @var array<class-string, class-string>
     */
    public array $bindings = [
        PrepaidLedger::class => DatabasePrepaidLedger::class,
        PrepaidCustomers::class => DatabasePrepaidCustomers::class,
        PrepaidMovementReader::class => DatabasePrepaidMovementReader::class,
    ];
}
