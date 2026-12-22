<?php

declare(strict_types=1);

namespace ShopTests\Regression;

use CURLFile;
use PHPUnit\Framework\Attributes\DataProvider;
use ShopTests\Support\Browser;
use ShopTests\Support\SiteTestCase;

/** The TinyMCE image manager, restored in 7355571. */
final class ImageManagerTest extends SiteTestCase
{
    private const URL = 'admin/image_manager';

    public static function anonymousRequests(): iterable
    {
        yield 'open' => [self::URL, null];
        yield 'capital Index' => [self::URL . '/Index', null];
        yield 'inherited method' => [self::URL . '/Delete_Selected', null];
        yield 'action' => [self::URL, ['action' => 'newfolder', 'type' => 'images', 'path' => '', 'name' => 'anonymous']];
    }

    #[DataProvider('anonymousRequests')]
    public function testAnonymousVisitorIsRefused(string $path, ?array $post): void
    {
        $response = $post === null ? $this->browser()->get($path) : $this->browser()->post($path, $post);

        self::assertSame(403, $response->status);
        self::assertDirectoryDoesNotExist($this->site->root . '/store/anonymous');
    }

    public function testConnectorCannotBeRequestedDirectly(): void
    {
        $response = $this->browser()->post('js/tiny_mce/plugins/images/connector/php/index.php', ['action' => 'showtree']);

        self::assertStringContainsString('No direct script access', $response->body);
    }

    public function testAdminCanMakeAFolderUploadAnImageAndDeleteIt(): void
    {
        $browser = $this->adminBrowser();
        $folder = $this->site->root . '/store/harness';

        $this->action($browser, ['action' => 'newfolder', 'type' => 'images', 'path' => '', 'name' => 'harness']);
        self::assertDirectoryExists($folder);

        $this->action($browser, [
            'action' => 'uploadfile', 'path' => '/harness', 'pathtype' => 'images',
            'upload[0]' => new CURLFile($this->picture(), 'image/png', 'square.png'),
        ]);
        self::assertFileExists("$folder/square.png");

        $listing = $this->action($browser, ['action' => 'showdir', 'path' => '/harness', 'pathtype' => 'images']);
        self::assertStringContainsString('square', $listing);

        $this->action($browser, [
            'action' => 'delfile', 'path' => '/harness', 'pathtype' => 'images',
            'md5' => md5_file($this->picture()), 'filename' => 'square.png',
        ]);
        self::assertFileDoesNotExist("$folder/square.png");
    }

    public function testAdminCannotLeaveTheStoreFolder(): void
    {
        $browser = $this->adminBrowser();

        $this->action($browser, ['action' => 'newfolder', 'type' => 'images', 'path' => '/..', 'name' => 'outside']);
        $this->action($browser, ['action' => 'newfolder', 'type' => 'images', 'path' => '', 'name' => '../outside']);
        // The "files" root does not exist, which on PHP 8 once allowed any absolute path.
        $this->action($browser, ['action' => 'newfolder', 'type' => 'files', 'path' => $this->site->root, 'name' => 'outside']);
        $this->action($browser, [
            'action' => 'uploadfile', 'path' => '/..', 'pathtype' => 'images',
            'upload[0]' => new CURLFile($this->picture(), 'image/png', 'outside.png'),
        ]);

        self::assertDirectoryDoesNotExist($this->site->root . '/outside');
        self::assertFileDoesNotExist($this->site->root . '/outside.png');
    }

    public function testPhpFilesCannotBeUploaded(): void
    {
        $script = $this->site->root . '/upload-source.txt';
        file_put_contents($script, '<?php echo 1;');

        $this->action($this->adminBrowser(), [
            'action' => 'uploadfile', 'path' => '', 'pathtype' => 'images',
            'upload[0]' => new CURLFile($script, 'text/plain', 'shell.php'),
        ]);

        self::assertFileDoesNotExist($this->site->root . '/store/shell.php');
    }

    private function action(Browser $browser, array $fields): string
    {
        $response = $browser->post(self::URL, $fields);
        $this->assertPage(self::URL, $response);

        return $response->body;
    }

    /** A 1x1 PNG. */
    private function picture(): string
    {
        $file = $this->site->root . '/upload-source.png';
        if (!is_file($file)) {
            file_put_contents($file, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
        }

        return $file;
    }
}
