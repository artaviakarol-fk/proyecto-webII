<?php

declare(strict_types=1);

namespace Src\Sales\SaleDrafts\Application\UseCases;

use DateTimeImmutable;
use Src\Sales\SaleDrafts\Application\Contracts\DraftCatalog;
use Src\Sales\SaleDrafts\Application\Contracts\DraftCustomers;
use Src\Sales\SaleDrafts\Application\Contracts\SaleInterpreter;
use Src\Sales\SaleDrafts\Application\DTOs\DraftCustomer;
use Src\Sales\SaleDrafts\Application\DTOs\DraftLine;
use Src\Sales\SaleDrafts\Application\DTOs\DraftProduct;
use Src\Sales\SaleDrafts\Application\DTOs\InterpretedItem;
use Src\Sales\SaleDrafts\Application\DTOs\SaleDraft;
use Src\Sales\SaleDrafts\Domain\Exceptions\SaleTextIsNotASaleException;
use Src\Sales\SaleDrafts\Domain\Services\NameMatcher;
use Src\Sales\SaleDrafts\Domain\ValueObjects\SaleText;
use Src\Shared\Domain\Contracts\NegocioContext;
use Src\Shared\Domain\ValueObjects\Money;

/**
 * US-308: the cashier writes "anote 2 leches y 1 pan a doña María en fiado" and gets a draft of the sale.
 *
 * The AI only turns the text into a structured answer that is validated with a schema. Everything else
 * is decided here against the real data of the negocio: which products and which customer the names
 * mean, whether the stock is enough and whether the sale fits the limit of fiado. Nothing is stored:
 * the sale is registered only when the cashier confirms it with the usual endpoints.
 */
final readonly class DraftSaleFromText
{
    /** Receive the negocio of the operation, the AI provider, the catalog and the customers. */
    public function __construct(
        private NegocioContext $context,
        private SaleInterpreter $interpreter,
        private DraftCatalog $catalog,
        private DraftCustomers $customers,
    ) {}

    /**
     * Build the draft; if the provider fails or answers something invalid, the exception says so and nothing changes.
     * A text that mentions no product ("hola") is the cashier's to fix, so it is a 422 and not a failure of the provider.
     */
    public function execute(string $text, DateTimeImmutable $at): SaleDraft
    {
        $text = new SaleText($text);
        $products = $this->catalog->products($this->context->current());
        $customers = $this->customers->all($at);

        $interpreted = $this->interpreter->interpret(
            $text,
            $this->mentionedFirst($text->value, array_map(fn (DraftProduct $product): string => $product->name, $products)),
            $this->mentionedFirst($text->value, array_map(fn (DraftCustomer $customer): string => $customer->name, $customers)),
        );

        if ($interpreted->items === []) {
            throw SaleTextIsNotASaleException::noProducts();
        }

        $warnings = [];
        [$lines, $notFound] = $this->lines($text->value, $interpreted->items, $products, $warnings);
        $total = array_reduce($lines, fn (Money $sum, DraftLine $line): Money => $sum->plus($line->subtotal), new Money(0));

        // A customer the cashier never wrote is something the model made up (or was told to repeat): it is dropped.
        $writtenCustomer = $interpreted->customer;

        if ($writtenCustomer !== null && ! NameMatcher::mentions($text->value, $writtenCustomer)) {
            $warnings[] = 'El asistente devolvió un cliente que no aparece en el texto; se ignoró.';
            $writtenCustomer = null;
        }

        $customer = $this->customer($text->value, $writtenCustomer, $customers, $warnings);
        $method = $interpreted->paymentMethod ?? ($writtenCustomer !== null ? 'fiado' : 'efectivo');
        $fits = $method === 'fiado' ? $this->fitsFiado($customer, $writtenCustomer, $total, $warnings) : null;

        return new SaleDraft($text->value, $method, $writtenCustomer, $customer, $lines, $notFound, $total, $fits, $warnings);
    }

    /**
     * The names the text mentions go first, so a big catalog cut by the provider never leaves them out.
     *
     * @param  list<string>  $names
     * @return list<string>
     */
    private function mentionedFirst(string $text, array $names): array
    {
        $mentioned = array_filter($names, fn (string $name): bool => NameMatcher::mentions($text, $name));

        return [...array_values($mentioned), ...array_values(array_diff_key($names, $mentioned))];
    }

    /**
     * Match each product the cashier named with one of the catalog, join repeated products in one line and check the stock.
     * The cashier's own text is the reference: a product that is not in it is never trusted blindly, a text that fits
     * several products is warned even when the model chose one, and what the model invents is not echoed back.
     *
     * @param  list<InterpretedItem>  $items
     * @param  list<DraftProduct>  $products
     * @param  list<string>  $warnings
     * @return array{0: list<DraftLine>, 1: list<InterpretedItem>}
     */
    private function lines(string $text, array $items, array $products, array &$warnings): array
    {
        $byName = [];

        foreach ($products as $product) {
            $byName[$product->name] = $product;
        }

        /** @var array<string, array{product: DraftProduct, written: string, quantity: int, times: int}> $found */
        $found = [];
        $notFound = [];
        $invented = false;

        foreach ($items as $item) {
            $match = NameMatcher::best($item->product, $byName);

            if ($match === null) {
                if (! NameMatcher::mentions($text, $item->product)) {
                    $invented = true;

                    continue;
                }

                $notFound[] = $item;
                $warnings[] = "No se encontró \"{$item->product}\" en el catálogo; agréguelo a mano.";

                continue;
            }

            [$product, $ambiguous, $partial] = $match;

            if (! NameMatcher::mentions($text, $product->name)) {
                $warnings[] = "{$product->name} no aparece en el texto; revise que sea el producto correcto.";
            } elseif ($ambiguous) {
                $warnings[] = "\"{$item->product}\" se parece a varios productos; revise que {$product->name} sea el correcto.";
            } elseif (NameMatcher::textAlsoFits($text, $product->name, array_map(strval(...), array_keys($byName)))) {
                $warnings[] = "El texto también coincide con otros productos además de {$product->name}; revise que sea el correcto.";
            } elseif ($partial) {
                $warnings[] = "\"{$item->product}\" coincide solo en parte con {$product->name}; revise que sea el correcto.";
            }

            $found[$product->id] ??= ['product' => $product, 'written' => $item->product, 'quantity' => 0, 'times' => 0];
            $found[$product->id]['quantity'] += $item->quantity;
            $found[$product->id]['times']++;
        }

        if ($invented) {
            $warnings[] = 'El asistente devolvió un producto que no aparece en el texto; se ignoró.';
        }

        $lines = [];

        foreach ($found as ['product' => $product, 'written' => $written, 'quantity' => $quantity, 'times' => $times]) {
            if ($times > 1) {
                $warnings[] = "{$product->name} aparece más de una vez; se juntó en una sola línea de {$quantity}.";
            }

            $enough = $quantity <= $product->sellable;

            if (! $enough) {
                $warnings[] = "No alcanza el stock de {$product->name}: se piden {$quantity} y hay {$product->sellable} para vender.";
            }

            $lines[] = new DraftLine($product, $written, $quantity, $product->price->times($quantity), $enough);
        }

        if ($lines === []) {
            $warnings[] = 'El borrador no tiene ningún producto del catálogo.';
        }

        return [$lines, $notFound];
    }

    /**
     * Match the customer the cashier named, if any, with one of the negocio.
     *
     * @param  list<DraftCustomer>  $customers
     * @param  list<string>  $warnings
     */
    private function customer(string $text, ?string $written, array $customers, array &$warnings): ?DraftCustomer
    {
        if ($written === null) {
            return null;
        }

        $byName = [];

        foreach ($customers as $customer) {
            $byName[$customer->name] = $customer;
        }

        $match = NameMatcher::best($written, $byName);

        if ($match === null) {
            $warnings[] = "No se encontró al cliente \"{$written}\"; selecciónelo a mano.";

            return null;
        }

        [$customer, $ambiguous, $partial] = $match;

        if ($ambiguous) {
            $warnings[] = "\"{$written}\" se parece a varios clientes; revise que {$customer->name} sea el correcto.";
        } elseif (NameMatcher::textAlsoFits($text, $customer->name, array_map(strval(...), array_keys($byName)))) {
            // A fiado written to the wrong person is the most delicate mistake: it waits for the cashier to check it.
            $warnings[] = "El texto también coincide con otros clientes además de {$customer->name}; revise que sea el correcto.";
        } elseif ($partial) {
            $warnings[] = "\"{$written}\" coincide solo en parte con {$customer->name}; revise que sea el cliente correcto.";
        }

        return $customer;
    }

    /**
     * On fiado, the customer has to be found, be active and the total has to fit what they can still owe.
     *
     * @param  list<string>  $warnings
     */
    private function fitsFiado(?DraftCustomer $customer, ?string $written, Money $total, array &$warnings): bool
    {
        if ($customer === null) {
            if ($written === null) {
                $warnings[] = 'Una venta a fiado necesita un cliente; selecciónelo a mano.';
            }

            return false;
        }

        if (! $customer->active) {
            $warnings[] = "{$customer->name} está inactivo y no puede comprar a fiado.";

            return false;
        }

        if ($total->cents > $customer->available->cents) {
            $warnings[] = "La venta no cabe en el fiado de {$customer->name}: le quedan ₡".number_format($customer->available->cents / 100, 0, ',', ' ').' disponibles.';

            return false;
        }

        return true;
    }
}
