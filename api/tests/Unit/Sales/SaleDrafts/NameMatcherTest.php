<?php

declare(strict_types=1);

namespace Tests\Unit\Sales\SaleDrafts;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Src\Sales\SaleDrafts\Domain\Services\NameMatcher;

final class NameMatcherTest extends TestCase
{
    /** @var array<string, string> */
    private const array CATALOG = [
        'Leche entera 1 L' => 'leche-entera',
        'Leche descremada 1 L' => 'leche-descremada',
        'Pan cuadrado' => 'pan',
        'Arroz 1 kg' => 'arroz',
        'Frijoles negros 900 g' => 'frijoles',
    ];

    /** Names written the way a cashier writes them find the product of the catalog. */
    #[DataProvider('written')]
    public function test_finds_the_product_ignoring_case_accents_and_plurals(string $written, ?string $expected, bool $ambiguous): void
    {
        $match = NameMatcher::best($written, self::CATALOG);

        $this->assertSame($expected, $match[0] ?? null);
        $this->assertSame($ambiguous, $match[1] ?? false);
    }

    /**
     * What the cashier writes, the product it means and whether another one is just as close.
     *
     * @return array<string, array{string, ?string, bool}>
     */
    public static function written(): array
    {
        return [
            'nombre completo' => ['Leche entera 1 L', 'leche-entera', false],
            'parte del nombre' => ['leche entera', 'leche-entera', false],
            'plural con -es' => ['panes', 'pan', false],
            'plural con -ces' => ['arroces', 'arroz', false],
            'plural sencillo' => ['frijoles', 'frijoles', false],
            'mayúsculas' => ['PAN', 'pan', false],
            'no existe' => ['café', null, false],
        ];
    }

    /** "2 leches" matches two products equally: one is proposed and the draft is marked as ambiguous. */
    public function test_two_products_just_as_close_are_ambiguous(): void
    {
        $match = NameMatcher::best('2 leches', self::CATALOG);

        $this->assertNotNull($match);
        $this->assertContains($match[0], ['leche-entera', 'leche-descremada']);
        $this->assertTrue($match[1]);
    }

    /**
     * Audit (point 5): "arroz con pollo" shares only "arroz" with "Arroz 1 kg". It is still proposed, but marked as a
     * partial match so the cashier is warned instead of getting a product that may not be the one they meant.
     */
    public function test_a_match_on_only_some_of_the_words_is_marked_as_partial(): void
    {
        $match = NameMatcher::best('arroz con pollo', self::CATALOG);

        $this->assertSame('arroz', $match[0] ?? null);
        $this->assertTrue($match[2] ?? false);
        $this->assertFalse(NameMatcher::best('leche entera', self::CATALOG)[2] ?? true);
        $this->assertFalse(NameMatcher::best('2 panes', self::CATALOG)[2] ?? true);
    }

    /** Second audit (#153): the text, and not the name the model chose, decides whether two names are told apart. */
    public function test_knows_whether_the_text_fits_another_name_just_as_well(): void
    {
        $breads = ['Pan cuadrado', 'Pan de molde integral', 'Leche entera 1 L'];

        $this->assertTrue(NameMatcher::textAlsoFits('1 pan', 'Pan cuadrado', $breads));
        $this->assertFalse(NameMatcher::textAlsoFits('1 pan cuadrado', 'Pan cuadrado', $breads));
        $this->assertFalse(NameMatcher::textAlsoFits('2 leches y 1 pan cuadrado', 'Leche entera 1 L', $breads));
        $this->assertTrue(NameMatcher::textAlsoFits('1 leche a doña María en fiado', 'Doña María Rodríguez', ['Doña María Rodríguez', 'María Pérez']));
        $this->assertFalse(NameMatcher::textAlsoFits('1 leche a doña María Rodríguez', 'Doña María Rodríguez', ['Doña María Rodríguez', 'María Pérez']));
        $this->assertFalse(NameMatcher::textAlsoFits('1 baguette', 'Pan cuadrado', $breads));
    }

    /** A name of the catalog that shares a word with the text is mentioned in it; used to send those names first. */
    public function test_knows_whether_a_name_is_mentioned_in_a_text(): void
    {
        $this->assertTrue(NameMatcher::mentions('anote 2 leches y 1 pan', 'Leche entera 1 L'));
        $this->assertTrue(NameMatcher::mentions('anote 2 leches y 1 pan', 'Pan cuadrado'));
        $this->assertFalse(NameMatcher::mentions('anote 2 leches y 1 pan', 'Arroz 1 kg'));
    }

    /** Customers are found with or without accents and courtesy words, and a different name is not forced. */
    public function test_finds_the_customer(): void
    {
        $customers = ['Doña María Rodríguez' => 'maria', 'Don José Alfaro' => 'jose'];

        $this->assertSame('maria', NameMatcher::best('doña maria', $customers)[0] ?? null);
        $this->assertSame('jose', NameMatcher::best('Jose Alfaro', $customers)[0] ?? null);
        $this->assertNull(NameMatcher::best('Josefa', $customers));
        $this->assertNull(NameMatcher::best('   ', $customers));
    }
}
