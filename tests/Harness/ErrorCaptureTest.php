<?php

declare(strict_types=1);

namespace ShopTests\Harness;

use ShopTests\Support\SiteTestCase;

/** If this fails, a passing run of the other tests means nothing. */
final class ErrorCaptureTest extends SiteTestCase
{
    public function testAWarningOnThePageIsCaught(): void
    {
        $response = $this->browser()->get('zz_canary');

        self::assertSame('canary', $response->body);
        self::assertStringContainsString('raised_on_purpose', $this->site->takeErrors());
    }
}
