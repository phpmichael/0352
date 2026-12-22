<?php

declare(strict_types=1);

namespace ShopTests\Regression;

use PHPUnit\Framework\Attributes\DataProvider;
use ShopTests\Support\SiteTestCase;
use ShopTests\Support\TestDatabase;

/** Fixed in a1844fd: some search types raised "undefined variable" warnings. */
final class BookSearchTest extends SiteTestCase
{
    public static function searches(): iterable
    {
        yield 'author' => ['books/search/author/' . TestDatabase::BOOK_AUTHOR];
        yield 'manufacturer' => ['books/search/manufacturer/Nobody'];
        yield 'category' => ['books/search/category/7'];
        yield 'tag' => ['books/search/tag/0'];
        yield 'no filter' => ['books/search'];
    }

    #[DataProvider('searches')]
    public function testSearchPageHasNoWarnings(string $path): void
    {
        $this->assertPage($path, $this->browser()->get($path));
    }

    public function testAuthorSearchShowsTheBookAndTheAuthorText(): void
    {
        $body = $this->browser()->get('books/search/author/' . TestDatabase::BOOK_AUTHOR)->body;

        self::assertStringContainsString(TestDatabase::BOOK_NAME, $body);
        self::assertStringContainsString(TestDatabase::BOOK_AUTHOR . ' biography', $body);
    }
}
