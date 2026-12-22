<?php

declare(strict_types=1);

namespace ShopTests\Regression;

use PHPUnit\Framework\Attributes\DataProvider;
use ShopTests\Support\Browser;
use ShopTests\Support\SiteTestCase;
use ShopTests\Support\TestDatabase;

final class CartTest extends SiteTestCase
{
    private const AJAX = ['X-Requested-With: XMLHttpRequest'];

    /** Fixed in e4d1c82: books have 16-character keys, which "add" rejected. */
    public function testBuyPutsTheBookInTheCart(): void
    {
        $browser = $this->browser();
        $this->buy($browser, qty: 2);

        $short = $browser->get('cart/short', self::AJAX);
        $this->assertPage('cart/short', $short);
        self::assertStringContainsString('25.00', $short->body, 'Total for two books');
    }

    /** Fixed in 642212a: a warning inside the cart view broke the page footer. */
    public function testCartPageListsTheBookWithoutWarnings(): void
    {
        $browser = $this->browser();
        $this->buy($browser);

        $cart = $browser->get('cart');
        $this->assertPage('cart', $cart);
        self::assertStringContainsString(TestDatabase::BOOK_NAME, $cart->body);
    }

    public static function badIds(): iterable
    {
        yield 'text' => ['abc'];
        yield 'zero' => ['0'];
        yield 'short key' => ['00AA'];
        yield 'no such book' => ['FFFFFFFFFFFFFFFF'];
    }

    #[DataProvider('badIds')]
    public function testBuyRefusesABadId(string $id): void
    {
        $response = $this->browser()->post('cart/add', ['id' => $id], self::AJAX);

        self::assertSame(1, json_decode($response->body, true)['error'] ?? null, $response->body);
    }

    private function buy(Browser $browser, int $qty = 1): void
    {
        $response = $browser->post('cart/add', ['id' => TestDatabase::BOOK_ID, 'qty' => $qty], self::AJAX);

        self::assertSame(1, json_decode($response->body, true)['success'] ?? null, $response->body);
    }
}
