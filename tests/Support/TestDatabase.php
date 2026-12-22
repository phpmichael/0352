<?php

declare(strict_types=1);

namespace ShopTests\Support;

use mysqli;
use RuntimeException;

/**
 * Rebuilds the test database from the local site's database.
 *
 * Every table gets the same structure, but rows are copied only for the content
 * tables below. Customers, orders, sessions and other personal data stay behind.
 */
final class TestDatabase
{
    public const ADMIN_EMAIL    = 'admin@example.test';
    public const CUSTOMER_EMAIL = 'customer@example.test';
    public const PASSWORD       = 'shop-tests-password';

    public const BOOK_ID     = '00000000000000AA';
    public const BOOK_NAME   = 'Harness Test Book';
    public const BOOK_SLUG   = 'harness-test-book';
    public const BOOK_PRICE  = '12.50';
    public const BOOK_AUTHOR = 'Testwriter';

    /** A table not listed here is created empty. */
    private const CONTENT_TABLES = [
        'articles', 'articles_categories_list', 'auto_responders', 'books', 'books_authors',
        'currency', 'documents', 'documents_categories_list', 'email_tpl', 'faq', 'filters',
        'filters_groups', 'form_answersets', 'form_answersets_values', 'form_containers',
        'form_inputs', 'forms', 'groups', 'groups_rights', 'lang', 'lang_gen', 'menu', 'pages',
        'poll_answers', 'poll_list', 'posts_categories', 'products_categories_list',
        'products_manufacturers', 'quiz_answers', 'quiz_categories_list', 'quiz_list',
        'quiz_questions', 'quiz_questions_copies', 'reports', 'settings', 'shipping',
        'slideshow', 'tags',
    ];

    /** Marks a database as ours, so that no other database is ever dropped. */
    private const MARKER = '_shop_tests_marker';

    /** Reads the active connection settings from a CodeIgniter database.php. */
    public static function config(string $file): array
    {
        defined('BASEPATH') || define('BASEPATH', dirname(__DIR__, 2) . '/system/');
        defined('ENVIRONMENT') || define('ENVIRONMENT', 'development');

        $db = [];
        $active_group = 'default';
        include $file;

        return $db[$active_group];
    }

    public static function rebuild(array $config, string $target): mysqli
    {
        $source = $config['database'];

        if ($target === $source || !preg_match('/^[A-Za-z0-9_-]+[_-]test$/', $target)) {
            throw new RuntimeException("Refusing to use '$target' as the test database: its name must end in -test or _test.");
        }

        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $db = new mysqli($config['hostname'], $config['username'], $config['password']);
        $db->set_charset($config['char_set'] ?: 'utf8');
        $db->query("SET SESSION sql_mode = '', foreign_key_checks = 0");

        if (self::column($db, 'SELECT schema_name FROM information_schema.schemata WHERE schema_name = ?', [$target])) {
            $marked = self::column($db, 'SELECT table_name FROM information_schema.tables WHERE table_schema = ? AND table_name = ?', [$target, self::MARKER]);
            if (!$marked) {
                throw new RuntimeException("Database '$target' exists but was not created by these tests, so it will not be dropped.");
            }
            $db->query("DROP DATABASE `$target`");
        }

        [$charset, $collation] = $db->execute_query(
            'SELECT default_character_set_name, default_collation_name FROM information_schema.schemata WHERE schema_name = ?',
            [$source]
        )->fetch_row();
        $db->query("CREATE DATABASE `$target` CHARACTER SET $charset COLLATE $collation");
        $db->query("CREATE TABLE `$target`.`" . self::MARKER . "` (id INT)");

        self::copyTables($db, $source, $target);
        $db->select_db($target);
        self::removeSecrets($db);
        self::seed($db);

        return $db;
    }

    private static function copyTables(mysqli $db, string $source, string $target): void
    {
        $tables = $db->execute_query(
            'SELECT table_name, table_type FROM information_schema.tables WHERE table_schema = ?',
            [$source]
        )->fetch_all();

        $views = [];
        foreach ($tables as [$table, $type]) {
            $copy = in_array($table, self::CONTENT_TABLES, true);

            if ($type === 'VIEW') {
                $refs = $db->execute_query(
                    'SELECT table_schema, table_name FROM information_schema.view_table_usage WHERE view_schema = ? AND view_name = ?',
                    [$source, $table]
                )->fetch_all();

                if (array_unique(array_column($refs, 0)) === [$source]) {
                    $views[] = $table;
                    continue;
                }

                // A view into another database would let the tests write there,
                // so it becomes an ordinary table holding the same rows.
                if (count($refs) !== 1) {
                    throw new RuntimeException("Cannot copy view '$table': it reads another database and more than one table.");
                }
                $like = "`{$refs[0][0]}`.`{$refs[0][1]}`";
            } else {
                $like = "`$source`.`$table`";
            }

            $db->query("CREATE TABLE `$target`.`$table` LIKE $like");
            if ($copy) {
                $db->query("INSERT INTO `$target`.`$table` SELECT * FROM `$source`.`$table`");
            }
        }

        foreach ($views as $view) {
            $sql = $db->query("SHOW CREATE VIEW `$source`.`$view`")->fetch_row()[1];
            $sql = preg_replace('/ DEFINER=`[^`]*`@`[^`]*`/', '', $sql);
            $db->select_db($target);
            $db->query(str_replace("`$source`.", "`$target`.", $sql));
        }
    }

    /** Blank API keys and passwords, so that no test can reach a real account. */
    private static function removeSecrets(mysqli $db): void
    {
        $db->query("UPDATE settings SET value = ''
                    WHERE param REGEXP 'api|token|password|bearer|uuid'
                       OR param LIKE 'turbosms%' OR param LIKE 'novaposhta%' OR param LIKE '%ukrposhta%'");
        $db->query("UPDATE settings SET value = 'shop@example.test' WHERE param IN ('site_email', 'send_email_from')");
    }

    private static function seed(mysqli $db): void
    {
        $adminGroup = self::column($db, "SELECT g.id FROM `groups` g JOIN groups_rights r ON r.group_id = g.id AND r.panel = 'admin'
                                         WHERE g.admin_access = 1 GROUP BY g.id ORDER BY COUNT(*) DESC, g.id LIMIT 1");
        if (!$adminGroup) {
            throw new RuntimeException('No group with admin access was found to give the test administrator.');
        }

        foreach ([[self::ADMIN_EMAIL, $adminGroup, 'Admin'], [self::CUSTOMER_EMAIL, 1, 'Customer']] as [$email, $group, $name]) {
            $db->execute_query(
                'INSERT INTO customers (group_id, email, password, name, surname, reg_date, last_logged)
                 VALUES (?, ?, ?, ?, ?, NOW(), NOW())',
                [$group, $email, md5(self::PASSWORD), $name, 'Tester']
            );
        }

        $db->execute_query(
            "INSERT INTO books (data_key, ISBN, name, slug, price, author, language, size, description, contents, in_stock)
             VALUES (?, '000-0000000000', ?, ?, ?, ?, 'UA', '', 'A book that exists only in the test database.', '', 1)",
            [self::BOOK_ID, self::BOOK_NAME, self::BOOK_SLUG, self::BOOK_PRICE, self::BOOK_AUTHOR]
        );
        $db->execute_query(
            'INSERT INTO books_authors (name, description) VALUES (?, ?)',
            [self::BOOK_AUTHOR, self::BOOK_AUTHOR . ' biography']
        );
    }

    private static function column(mysqli $db, string $sql, array $params = []): mixed
    {
        $row = $db->execute_query($sql, $params)->fetch_row();

        return $row[0] ?? null;
    }
}
