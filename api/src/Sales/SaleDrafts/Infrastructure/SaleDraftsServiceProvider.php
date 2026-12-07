<?php

declare(strict_types=1);

namespace Src\Sales\SaleDrafts\Infrastructure;

use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\ServiceProvider;
use LogicException;
use Src\Sales\SaleDrafts\Application\Contracts\DraftCatalog;
use Src\Sales\SaleDrafts\Application\Contracts\DraftCustomers;
use Src\Sales\SaleDrafts\Application\Contracts\SaleInterpreter;
use Src\Sales\SaleDrafts\Infrastructure\Ai\ConcurrencyLimitedSaleInterpreter;
use Src\Sales\SaleDrafts\Infrastructure\Ai\GeminiSaleInterpreter;
use Src\Sales\SaleDrafts\Infrastructure\Console\EvaluateSaleDraftsCommand;
use Src\Sales\SaleDrafts\Infrastructure\Credit\CreditDraftCustomers;
use Src\Sales\SaleDrafts\Infrastructure\Persistence\DatabaseDraftCatalog;

final class SaleDraftsServiceProvider extends ServiceProvider
{
    /**
     * Ports of the module bound to their adapters.
     *
     * @var array<class-string, class-string>
     */
    public array $bindings = [
        DraftCatalog::class => DatabaseDraftCatalog::class,
        DraftCustomers::class => CreditDraftCustomers::class,
    ];

    /**
     * The AI provider gets its key, model and address from config/services.php, which reads the .env file, and is
     * wrapped so that only GEMINI_MAX_CONCURRENT drafts wait for it at the same time.
     */
    public function register(): void
    {
        $this->app->bind(SaleInterpreter::class, function (): ConcurrencyLimitedSaleInterpreter {
            $gemini = new GeminiSaleInterpreter(
                is_string($key = config('services.gemini.key')) && $key !== '' ? $key : null,
                config()->string('services.gemini.model'),
                config()->string('services.gemini.base_url'),
                array_values(array_filter(array_map(trim(...), explode(',', config()->string('services.gemini.fallback_models', ''))))),
            );
            $store = Cache::store(config()->string('services.gemini.lock_store', 'file'))->getStore();

            if (! $store instanceof LockProvider) {
                throw new LogicException('El almacén de services.gemini.lock_store no permite bloqueos.');
            }

            return new ConcurrencyLimitedSaleInterpreter($gemini, $store, max(1, config()->integer('services.gemini.max_concurrent', 2)));
        });
    }

    /** Register the command that runs the evaluation cases against the real provider. */
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([EvaluateSaleDraftsCommand::class]);
        }
    }
}
