<?php

declare(strict_types=1);

namespace ShopTests\Regression;

use CI_Security;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Fixed in 904f2df: on PHP 7 and later the filter deleted harmless HTML tags.
 * Runs the framework class directly, so it needs no database or web server.
 */
final class XssFilterTest extends TestCase
{
    private static CI_Security $security;

    public static function setUpBeforeClass(): void
    {
        $repo = dirname(__DIR__, 2);
        defined('BASEPATH') || define('BASEPATH', "$repo/system/");
        defined('APPPATH') || define('APPPATH', "$repo/application/");
        defined('ENVIRONMENT') || define('ENVIRONMENT', 'development');
        require_once dirname(__DIR__) . '/Support/stubs/no_logging.php';
        require_once BASEPATH . 'core/Common.php';
        require_once BASEPATH . 'core/Security.php';

        self::$security = new CI_Security();
    }

    public static function harmless(): iterable
    {
        yield 'link' => ['<a href="/books?a=1&amp;b=2">all books</a>', '<a href="/books?a=1&b=2">all books</a>'];
        yield 'image' => ['<img src="/store/bridge.jpg" alt="bridge" />', '<img src="/store/bridge.jpg" alt="bridge" />'];
        yield 'formatting' => ['<p><strong>New</strong> arrivals</p>', '<p><strong>New</strong> arrivals</p>'];
    }

    #[DataProvider('harmless')]
    public function testHarmlessHtmlIsKept(string $html, string $expected): void
    {
        self::assertSame($expected, self::$security->xss_clean($html));
    }

    public static function attacks(): iterable
    {
        yield 'script tag' => ['<script>alert(1)</script>'];
        yield 'script link' => ['<a href="javascript:alert(1)">x</a>'];
        yield 'decimal entity' => ['<a href="&#106;avascript:alert(1)">x</a>'];
        yield 'hex entity' => ['<a href="&#x6A;avascript:alert(1)">x</a>'];
        yield 'event handler' => ['<img src="x" onerror="alert(1)">'];
    }

    #[DataProvider('attacks')]
    public function testAttacksAreStripped(string $html): void
    {
        $clean = self::$security->xss_clean($html);

        self::assertDoesNotMatchRegularExpression('/<script|javascript:|&#x?[0-9a-f]+;?avascript|onerror/i', $clean);
    }
}
