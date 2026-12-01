<?php

declare(strict_types=1);

namespace Genesis\Framework;

/**
 * Test platform page: the current page is the active menu item of the test platform
 * menu (tests/integration/Support/Menu.php, "home"). Real platforms build the URL of
 * the current CMS page (src/platforms/<platform>/classes/Genesis/Framework/Page.php).
 */
class Page extends Base\Page
{
    public function url(array $args = []): string
    {
        $url = '/home';

        return $args ? $url . '?' . http_build_query($args) : $url;
    }
}
