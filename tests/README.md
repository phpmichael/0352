# Tests

PHPUnit tests that request pages from a throwaway copy of the shop.

```sh
cd tests
composer install
composer test
```

The runner needs PHP 8.4.1 or newer, MySQL, and an installed local shop to take
settings and data from.

## What a run does

1. Copies the shop's database to `<name>-test`, replacing the last copy. Content
   tables get their rows; customers, orders, sessions and other personal data do
   not. API keys and passwords in `settings` are blanked. A test administrator,
   customer and book are added.
2. Builds a temporary site from **this checkout's code** and the local shop's
   settings, and serves it with PHP's built-in server. Outgoing mail is discarded.
3. Fails any page test during which the site logged a PHP warning or error.
   Notices and deprecations are not reported, as in the shop's own `index.php`.

The local shop and its database are only read.

| Setting        | Default              | Meaning                                  |
|----------------|----------------------|------------------------------------------|
| `SHOP_SITE`    | `../v-shop`          | Installed shop to copy (path beside the checkout) |
| `SHOP_TEST_DB` | `<database>-test`    | Test database name; must end in `-test` or `_test` |
| `SHOP_PHP`     | the PHP running PHPUnit | PHP that serves the site, e.g. `php7.3` |
| `SHOP_KEEP`    | unset                | Set to keep the temporary site for a look |

## Layout

- `Harness/` checks that warnings really are caught.
- `Smoke/` opens the public pages and the enabled admin sections.
- `Regression/` covers bugs that were fixed. `XssFilterTest` needs no database:
  `vendor/bin/phpunit --filter XssFilterTest`.

Pages that are already broken are listed in `KNOWN_BROKEN` in the smoke tests.
They show as skipped, and fail the run once they work, so the list stays current.

The `acceptance/`, `functional/`, `unit/`, `_data/` and `_helpers/` folders are
the older Codeception setup and are not used by these tests.
