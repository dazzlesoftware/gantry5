<?php

namespace Genesis\Tests\PHP83;

use PHPUnit\Framework\TestCase;

/**
 * Security regression: no template or script may load code from domains taken
 * over in the 2024 polyfill.io supply-chain attack (they served malicious
 * JavaScript to visitors). 33 theme particles loaded cdn.polyfill.io.
 */
final class CompromisedCdnTest extends TestCase
{
    private const DOMAINS = ['polyfill.io', 'polyfill.com', 'bootcss.com', 'bootcdn.net', 'staticfile.net', 'staticfile.org', 'unionadjs.com', 'xhsbpza.com', 'union.macoms.la', 'newcrbpc.com'];

    public function testNoScriptsFromCompromisedDomains(): void
    {
        $root = dirname(__DIR__, 2);
        $pattern = '#(?:https?:)?//(?:[a-z0-9-]+\.)*(?:' . implode('|', array_map(static fn (string $d): string => preg_quote($d, '#'), self::DOMAINS)) . ')\b#i';

        $found = [];
        foreach (['themes', 'engines', 'platforms', 'assets', 'src'] as $folder) {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $folder, \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                $path = str_replace('\\', '/', $file->getPathname());
                if (!in_array($file->getExtension(), ['twig', 'php', 'js', 'html', 'yaml', 'json'], true) || preg_match('#/(vendor|node_modules)/#', $path)) {
                    continue;
                }
                if (preg_match($pattern, (string) file_get_contents($path))) {
                    $found[] = substr($path, strlen(str_replace('\\', '/', $root)) + 1);
                }
            }
        }

        self::assertSame([], $found);
    }
}
