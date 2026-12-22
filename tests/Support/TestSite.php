<?php

declare(strict_types=1);

namespace ShopTests\Support;

use mysqli;
use RuntimeException;

/**
 * A throwaway copy of the shop: this checkout's code, the local site's settings,
 * the test database, and PHP's built-in server. Built once per test run.
 */
final class TestSite
{
    private static ?self $instance = null;

    public readonly string $url;
    public readonly string $root;
    public readonly mysqli $db;

    /** @var resource|null */
    private $server = null;

    public static function instance(): self
    {
        return self::$instance ??= new self();
    }

    private function __construct()
    {
        $repo   = dirname(__DIR__, 2);
        $source = rtrim(getenv('SHOP_SITE') ?: dirname($repo) . '/v-shop', '/');

        foreach (["$source/index.php", "$source/application/config/database.php"] as $file) {
            if (!is_file($file)) {
                throw new RuntimeException("$file not found. Set SHOP_SITE to the folder of an installed shop.");
            }
        }

        $config = TestDatabase::config("$source/application/config/database.php");
        $testDb = getenv('SHOP_TEST_DB') ?: $config['database'] . '-test';
        $this->db = TestDatabase::rebuild($config, $testDb);

        $port = self::freePort();
        $this->url  = "http://127.0.0.1:$port/";
        $this->root = sys_get_temp_dir() . '/shop-tests-' . bin2hex(random_bytes(6));

        register_shutdown_function($this->stop(...));

        $this->build($repo, $source, $testDb);
        $this->start($port);
    }

    /** Returns the PHP errors the site has logged since the last call. */
    public function takeErrors(): string
    {
        $log = $this->root . '/php-errors.log';
        clearstatcache(true, $log);
        if (!is_file($log)) {
            return '';
        }
        $errors = file_get_contents($log);
        unlink($log);

        return trim($errors);
    }

    private function build(string $repo, string $source, string $testDb): void
    {
        $app = $this->root . '/application';
        foreach (['', '/cache', '/logs', '/errors', '/config', '/controllers'] as $dir) {
            mkdir($app . $dir, 0700, true);
        }

        copy("$source/index.php", $this->root . '/index.php');

        // Copies, because the site writes into these folders (uploads, minified files).
        foreach (['css', 'fonts', 'js', 'themes'] as $dir) {
            self::copyTree("$repo/$dir", "{$this->root}/$dir");
        }
        foreach (['images', 'store'] as $dir) {
            self::copyTree("$source/$dir", "{$this->root}/$dir");
        }
        symlink("$repo/system", $this->root . '/system');

        foreach (['core', 'helpers', 'hooks', 'language', 'libraries', 'models', 'third_party', 'views'] as $dir) {
            symlink("$repo/application/$dir", "$app/$dir");
        }

        // A folder of links, so that the test-only controller below can sit beside them.
        foreach (self::entries("$repo/application/controllers") as $name) {
            symlink("$repo/application/controllers/$name", "$app/controllers/$name");
        }
        copy(__DIR__ . '/stubs/zz_canary.php', "$app/controllers/zz_canary.php");

        // Settings: the site's own files where it has them, this checkout's otherwise.
        foreach (self::entries("$source/application/config") as $name) {
            $file = "$source/application/config/$name";
            if (is_link($file) && is_file("$repo/application/config/$name")) {
                symlink("$repo/application/config/$name", "$app/config/$name");
            } else {
                copy($file, "$app/config/$name");
            }
        }
        self::append("$app/config/database.php", sprintf('$db[$active_group][\'database\'] = %s;', var_export($testDb, true)));
        self::append("$app/config/config.php", implode("\n", [
            "\$config['relative_url'] = '/';",
            sprintf('$config[\'base_url\'] = %s;', var_export($this->url, true)),
            "\$config['static_url'] = \$config['base_url'];",
            "\$config['cookie_domain'] = '';",
            "\$config['cookie_path'] = '/';",
            "\$config['sess_time_to_update'] = 2;", // short, so SessionTest need not wait 5 minutes
        ]));

        // Error pages that also record the error where takeErrors() can find it.
        self::copyTree("$repo/application/errors", "$app/errors");
        copy(__DIR__ . '/stubs/error_php.php', "$app/errors/error_php.php");
        $record = "<?php file_put_contents(__DIR__ . '/../../php-errors.log', \$heading . ': ' . strip_tags(implode(' ', (array) \$message)) . \"\\n\", FILE_APPEND); ?>\n";
        foreach (['error_db.php', 'error_general.php'] as $view) {
            file_put_contents("$app/errors/$view", $record . file_get_contents("$repo/application/errors/$view"));
        }
    }

    private function start(int $port): void
    {
        $command = [
            getenv('SHOP_PHP') ?: PHP_BINARY,
            '-d', 'short_open_tag=1',
            '-d', 'display_errors=0',
            '-d', 'log_errors=1',
            '-d', 'error_log=' . $this->root . '/php-errors.log',
            '-d', 'sendmail_path=/bin/true', // no test may send mail
            '-d', 'xdebug.mode=off',
            '-S', "127.0.0.1:$port",
            '-t', $this->root,
            __DIR__ . '/stubs/router.php',
        ];
        $log = ['file', $this->root . '/server.log', 'a'];
        $this->server = proc_open($command, [['pipe', 'r'], $log, $log], $pipes, $this->root) ?: null;

        for ($i = 0; $i < 100; $i++) {
            if ($this->server && ($socket = @fsockopen('127.0.0.1', $port))) {
                fclose($socket);

                return;
            }
            usleep(50_000);
        }
        throw new RuntimeException('The test web server did not start: ' . @file_get_contents($this->root . '/server.log'));
    }

    private function stop(): void
    {
        if ($this->server) {
            proc_terminate($this->server);
            proc_close($this->server);
            $this->server = null;
        }
        if (getenv('SHOP_KEEP')) {
            fwrite(STDERR, "\nTest site kept in {$this->root}\n");

            return;
        }
        self::remove($this->root);
    }

    private static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $name = stream_socket_get_name($socket, false);
        fclose($socket);

        return (int) substr($name, strrpos($name, ':') + 1);
    }

    /** @return list<string> */
    private static function entries(string $dir): array
    {
        return array_values(array_diff(scandir($dir), ['.', '..']));
    }

    private static function copyTree(string $from, string $to): void
    {
        if (!is_dir($from)) {
            copy($from, $to);

            return;
        }
        is_dir($to) || mkdir($to, 0700, true);
        foreach (self::entries($from) as $name) {
            self::copyTree("$from/$name", "$to/$name");
        }
    }

    /** Deletes a tree without ever following a link into the real code. */
    private static function remove(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            unlink($path);
        } elseif (is_dir($path)) {
            foreach (self::entries($path) as $name) {
                self::remove("$path/$name");
            }
            rmdir($path);
        }
    }

    private static function append(string $file, string $php): void
    {
        $code = preg_replace('/\?>\s*$/', '', file_get_contents($file));
        file_put_contents($file, $code . "\n" . $php . "\n");
    }
}
