<?php

declare(strict_types=1);

namespace ShopTests\Support;

final class Response
{
    public function __construct(
        public readonly int $status,
        public readonly string $body,
        /** Where the request ended up, relative to the site root. */
        public readonly string $path,
        /** Set when the page redirected away from the test site. */
        public readonly string $leftFor = '',
    ) {
    }
}
