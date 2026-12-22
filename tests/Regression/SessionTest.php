<?php

declare(strict_types=1);

namespace ShopTests\Regression;

use ShopTests\Support\SiteTestCase;

/**
 * Parallel AJAX requests used to lose the session when its ID was due to change.
 * AJAX requests now keep the ID but still count as activity; page loads change it.
 */
final class SessionTest extends SiteTestCase
{
    public function testAjaxKeepsTheSessionIdAndAPageLoadChangesIt(): void
    {
        $this->site->db->query('DELETE FROM sessions');
        $browser = $this->browser();
        $browser->get('cart');
        $first = $this->session();

        sleep(3); // the test site renews session IDs after 2 seconds

        $browser->get('cart/short', ['X-Requested-With: XMLHttpRequest']);
        $afterAjax = $this->session();
        self::assertSame($first['session_id'], $afterAjax['session_id'], 'AJAX must not change the ID.');
        self::assertGreaterThan($first['last_activity'], $afterAjax['last_activity'], 'AJAX must keep the session alive.');

        $browser->get('cart');
        self::assertNotSame($first['session_id'], $this->session()['session_id'], 'A page load must change the ID.');
    }

    /** @return array{session_id: string, last_activity: string} */
    private function session(): array
    {
        $rows = $this->site->db->query('SELECT session_id, last_activity FROM sessions')->fetch_all(MYSQLI_ASSOC);
        self::assertCount(1, $rows);

        return $rows[0];
    }
}
