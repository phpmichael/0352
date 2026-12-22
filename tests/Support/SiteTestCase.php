<?php

declare(strict_types=1);

namespace ShopTests\Support;

use PHPUnit\Framework\TestCase;

/** Base class for tests that request pages. Any PHP error on the site fails the test. */
abstract class SiteTestCase extends TestCase
{
    protected TestSite $site;

    protected function setUp(): void
    {
        $this->site = TestSite::instance();
        $this->site->takeErrors();
    }

    protected function assertPostConditions(): void
    {
        $this->assertNoPhpErrors();
    }

    protected function assertNoPhpErrors(): void
    {
        self::assertSame('', $this->site->takeErrors(), 'The site logged PHP errors.');
    }

    /** The page was served: no errors, status 200, and no redirect elsewhere. */
    protected function assertPage(string $path, Response $response): void
    {
        $this->assertNoPhpErrors();
        self::assertSame(200, $response->status, "Status of $path");
        self::assertSame('', $response->leftFor, "$path redirected away from the site");
    }

    /**
     * For a page that is already broken: skipped while it still fails, and fails
     * the run once it works, so that it gets taken off the known list.
     */
    protected function assertStillBroken(string $path, Response $response, string $reason): never
    {
        $broken = $this->site->takeErrors() !== '' || $response->status !== 200;
        self::assertTrue($broken, "$path works now: remove it from KNOWN_BROKEN.");
        self::markTestSkipped("Known broken: $reason");
    }

    protected function browser(): Browser
    {
        return new Browser($this->site->url);
    }

    protected function adminBrowser(): Browser
    {
        $browser = $this->browser();
        $response = $browser->post('a-login', ['email' => TestDatabase::ADMIN_EMAIL, 'password' => TestDatabase::PASSWORD]);
        self::assertStringStartsWith('admin/dashboard', $response->path, 'The test administrator could not log in.');

        return $browser;
    }
}
