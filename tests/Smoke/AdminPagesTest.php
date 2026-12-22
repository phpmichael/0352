<?php

declare(strict_types=1);

namespace ShopTests\Smoke;

use PHPUnit\Framework\Attributes\DataProvider;
use ShopTests\Support\SiteTestCase;

final class AdminPagesTest extends SiteTestCase
{
    /** Controllers with no page of their own to open. */
    private const NO_PAGE = ['grabber', 'image_manager', 'orders_customer_info', 'spiderweb'];

    private const KNOWN_BROKEN = [
        'agenda' => 'the page tries to load a model with an empty name ("_model")',
        'tags' => 'the query orders by an "id" column that the tags table does not have',
    ];

    public static function pages(): iterable
    {
        foreach (glob(dirname(__DIR__, 2) . '/application/controllers/admin/*.php') as $file) {
            $name = basename($file, '.php');
            if (!in_array($name, self::NO_PAGE, true)) {
                yield $name => [$name];
            }
        }
    }

    #[DataProvider('pages')]
    public function testPageLoads(string $controller): void
    {
        if ($controller !== 'dashboard' && !in_array($controller, $this->enabledSections(), true)) {
            self::markTestSkipped('This section is not enabled in the site settings.');
        }

        $path = "admin/$controller";
        $response = $this->adminBrowser()->get($path);

        if (isset(self::KNOWN_BROKEN[$controller])) {
            $this->assertStillBroken($path, $response, self::KNOWN_BROKEN[$controller]);
        }

        $this->assertPage($path, $response);
        self::assertStringStartsWith($path, $response->path, "$path redirected to {$response->path}");
    }

    /** @return list<string> */
    private function enabledSections(): array
    {
        $row = $this->site->db->query("SELECT value FROM settings WHERE param = 'available_admin_sections'")->fetch_row();

        return explode(',', $row[0] ?? '');
    }

    public function testAnonymousVisitorIsSentToTheLoginForm(): void
    {
        $response = $this->browser()->get('admin/dashboard');

        self::assertStringContainsString('managers/signin', $response->path);
    }
}
