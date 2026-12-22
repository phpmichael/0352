<?php

declare(strict_types=1);

namespace ShopTests\Smoke;

use PHPUnit\Framework\Attributes\DataProvider;
use ShopTests\Support\SiteTestCase;
use ShopTests\Support\TestDatabase;

final class PublicPagesTest extends SiteTestCase
{
    private const KNOWN_BROKEN = [
        'poll' => 'no theme has a poll/index view, so the page returns error 500',
    ];

    public static function pages(): iterable
    {
        $paths = [
            '', 'ru', 'ua',
            'books', 'books/search', 'books/index/category/7', 'books/search/category/7',
            'book/' . TestDatabase::BOOK_SLUG,
            'cart', 'cart/short', 'cart/dialog',
            'customers/signin', 'customers/register', 'customers/forgot_pass',
            'contact_us', 'faq', 'request_call', 'articles', 'documents', 'quiz', 'poll',
            'wishlist', 'subscribe', 'a-login',
        ];
        foreach ($paths as $path) {
            yield '/' . $path => [$path];
        }
    }

    #[DataProvider('pages')]
    public function testPageLoads(string $path): void
    {
        $response = $this->browser()->get($path);

        if (isset(self::KNOWN_BROKEN[$path])) {
            $this->assertStillBroken("/$path", $response, self::KNOWN_BROKEN[$path]);
        }

        $this->assertPage($path, $response);
    }

    /** Catches pages that the list above does not name, such as articles. */
    public function testEveryPageLinkedFromTheHomePageLoads(): void
    {
        $browser = $this->browser();
        $home = $browser->get('');

        preg_match_all('/href="' . preg_quote($this->site->url, '/') . '([^"#]*)"|href="\/([^"#\/][^"#]*)"/', $home->body, $links);
        $paths = array_unique(array_filter(array_map(static fn ($a, $b) => $a . $b, $links[1], $links[2])));
        $paths = array_filter($paths, static fn ($path) => !preg_match('/\.(css|js|png|jpe?g|gif|ico)(\?|$)/', $path));
        self::assertNotEmpty($paths, 'No links were found on the home page.');

        $failures = [];
        foreach ($paths as $path) {
            $response = $browser->get(html_entity_decode($path));
            $errors = $this->site->takeErrors();
            if ($response->status !== 200 || $errors !== '') {
                $failures[] = "/$path: status {$response->status} $errors";
            }
        }
        self::assertSame([], $failures);
    }

    public function testMissingPageGivesNotFound(): void
    {
        self::assertSame(404, $this->browser()->get('book/no-such-book')->status);
        $this->site->takeErrors(); // show_404() may record the miss, which is expected
    }
}
