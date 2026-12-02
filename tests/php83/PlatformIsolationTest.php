<?php

namespace Genesis\Tests\PHP83;

use PHPUnit\Framework\TestCase;

/**
 * CMS platform isolation: shared code talks to platforms only through
 * adapters (Platform methods, capabilities, content providers), and each
 * distribution only packages its own platform layer.
 */
final class PlatformIsolationTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = dirname(__DIR__, 2);
    }

    public function testSharedParticlesDoNotCallPlatformApisDirectly(): void
    {
        $offenders = [];
        foreach (glob($this->root . '/engines/common/genesis-core/particles/*.{twig,yaml}', GLOB_BRACE) ?: [] as $file) {
            $source = (string) file_get_contents($file);
            if (preg_match('/\b(joomla|wordpress)\s+is\s+defined|\bjoomla\.finder\b|\bwordpress\.query_posts\b|genesis\.platform\.name\s*==|type:\s*(joomla|wordpress)\./', $source)) {
                $offenders[] = basename($file);
            }
        }

        self::assertSame([], $offenders, 'Shared particles must use genesis.content (providers) or platform capabilities.');
    }

    public function testThemeSearchParticlesUseThePlatformSearchCapability(): void
    {
        $templates = glob($this->root . '/themes/*/common/particles/search.html.twig') ?: [];
        self::assertNotEmpty($templates);
        $offenders = [];
        foreach ($templates as $file) {
            $source = (string) file_get_contents($file);
            if (preg_match('/genesis\.platform\.name\s*==|\b(joomla|wordpress|grav)\.[a-z]/', $source) || !str_contains($source, 'genesis.platform.searchForm()')) {
                $offenders[] = str_replace($this->root . '/', '', str_replace('\\', '/', $file));
            }
        }

        self::assertSame([], $offenders, 'Theme search particles render the site search the platform describes (Platform::searchForm()).');
    }

    public function testSharedPhpDoesNotBranchOnPlatforms(): void
    {
        // Direct-access guards and platform detection are the only allowed checks.
        $allowed = ['Framework/Base/Genesis.php', 'Framework/Theme.php'];
        $offenders = [];

        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root . '/src/classes/Genesis', \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $path = str_replace('\\', '/', $file->getPathname());
            $relative = substr($path, strlen($this->root . '/src/classes/Genesis/'));
            $source = (string) file_get_contents($path);

            if (!in_array($relative, $allowed, true) && preg_match("/defined\\('(ABSPATH|_JEXEC|IN_PHPBB|GRAV_ROOT)'\\)|^use\\s+Joomla\\\\|\\\\WP_Query|WP_Filesystem\\(/m", $source)) {
                $offenders[] = $relative;
            }
        }

        self::assertSame([], $offenders);
    }

    public function testContentProvidersLiveInTheirPlatformLayer(): void
    {
        self::assertFileExists($this->root . '/src/platforms/joomla/classes/Genesis/Joomla/Content/Provider/ArticlesProvider.php');
        self::assertFileExists($this->root . '/src/platforms/joomla/classes/Genesis/Joomla/Content/Provider/GenesisComponentProvider.php');
        self::assertFileExists($this->root . '/src/platforms/wordpress/classes/Genesis/WordPress/Content/PostTypeProvider.php');

        foreach (glob($this->root . '/src/classes/Genesis/Component/Content/Provider/*.php') ?: [] as $file) {
            // Code only: documentation may mention CMS examples.
            $source = '';
            foreach (token_get_all((string) file_get_contents($file)) as $token) {
                if (!is_array($token) || !in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                    $source .= is_array($token) ? $token[1] : $token;
                }
            }
            self::assertDoesNotMatchRegularExpression('/Joomla\\\\|WP_|get_post|com_(content|blog|academy|codex)/', $source, basename($file) . ' must stay platform independent.');
        }

        // Academy, Blog and Codex are Joomla components: nothing outside the Joomla layer may know them.
        foreach (['src/platforms/wordpress', 'src/platforms/grav', 'src/platforms/phpbb', 'engines/wordpress', 'engines/common'] as $dir) {
            $hits = [];
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root . '/' . $dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                $path = str_replace('\\', '/', $file->getPathname());
                if (preg_match('#/(node_modules|vendor|css-compiled|scss)/#', $path) || !in_array($file->getExtension(), ['php', 'twig', 'yaml'], true)) {
                    continue;
                }
                if (preg_match('/com_(blog|academy|codex)|GenesisComponentProvider/', (string) file_get_contents($path))) {
                    $hits[] = $path;
                }
            }
            self::assertSame([], $hits, "{$dir} must not reference the Genesis Joomla components.");
        }
    }

    public function testPlatformsRegisterProvidersThroughTheAdapter(): void
    {
        $base = (string) file_get_contents($this->root . '/src/classes/Genesis/Framework/Base/Platform.php');
        self::assertStringContainsString('public function registerContentProviders(ContentProviderRegistry $registry): void', $base);
        self::assertStringContainsString('public function getContentCache(): ContentCacheInterface', $base);

        $joomla = (string) file_get_contents($this->root . '/src/platforms/joomla/classes/Genesis/Framework/Platform.php');
        self::assertStringContainsString("'onGenesisContentProviders'", $joomla, 'Joomla extensions register providers with a Joomla event.');

        $wordpress = (string) file_get_contents($this->root . '/src/platforms/wordpress/classes/Genesis/Framework/Platform.php');
        self::assertStringContainsString("do_action('genesis_content_providers', \$registry)", $wordpress, 'WordPress plugins register providers with an action.');

        $genesis = (string) file_get_contents($this->root . '/src/classes/Genesis/Framework/Base/Genesis.php');
        self::assertStringContainsString("\$instance['content']", $genesis);

        // Nothing may replace the content provider service (the admin forms use genesis.content).
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root . '/src', \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->getExtension() === 'php' && !str_ends_with(str_replace('\\', '/', $file->getPathname()), 'Framework/Base/Genesis.php')) {
                self::assertDoesNotMatchRegularExpression("/(container|instance|genesis)\\['content'\\]\\s*=[^=>]/", (string) file_get_contents($file->getPathname()), $file->getPathname());
            }
        }
    }

    public function testEachDistributionPackagesOnlyItsOwnPlatform(): void
    {
        foreach (['joomla', 'wordpress', 'grav', 'phpbb'] as $platform) {
            $xml = (string) file_get_contents($this->root . "/bin/builder/build-{$platform}.xml");
            foreach (['joomla', 'wordpress', 'grav', 'phpbb'] as $other) {
                if ($other === $platform) {
                    continue;
                }
                self::assertDoesNotMatchRegularExpression("#(platforms|engines)\\}?/{$other}\\b#", $xml, "build-{$platform}.xml must not package {$other} files.");
                self::assertStringNotContainsString("src/platforms/{$other}", $xml);
            }
        }
    }

    public function testContentParticlesOfferManualOrCmsContent(): void
    {
        $particles = [
            'articlesscroller' => 'items', 'accordion' => 'items', 'contentcarousel' => 'slides', 'contentcarouselpro' => 'slides',
            'dynamictabs' => 'items', 'imagecarousel' => 'items', 'swipercarousel' => 'items', 'timeline' => 'items',
            'teamcarousel' => 'members', 'testimonialcarousel' => 'items',
        ];
        $dir = $this->root . '/engines/common/genesis-core/particles/';

        foreach ($particles as $particle => $list) {
            $yaml = (string) file_get_contents($dir . $particle . '.yaml');
            self::assertStringContainsString('type: content/source', $yaml, $particle);
            self::assertMatchesRegularExpression('/^    ' . $list . ":\n      type: collection\\.list\n      show_when: \\{field: content\\.source, value: manual\\}/m", $yaml, "{$particle}: manual items only show for Manual Content.");

            $twig = (string) file_get_contents($dir . $particle . '.html.twig');
            self::assertStringContainsString('genesis.content.items(', $twig, $particle);
        }

        // Single testimonial: manual fields are hidden for CMS sources.
        $card = (string) file_get_contents($dir . 'testimonialcard.yaml');
        self::assertStringContainsString('type: content/source', $card);
        self::assertSame(6, substr_count($card, 'show_when: {field: content.source, value: manual}'));
        self::assertStringContainsString('genesis.content.items(', (string) file_get_contents($dir . 'testimonialcard.html.twig'));

        // Particles with CMS content never reuse rendered HTML (static particle cache).
        self::assertStringContainsString("\$genesis['content']->isDynamic(\$particle['content'])", (string) file_get_contents($this->root . '/src/classes/Genesis/Component/Theme/ThemeTrait.php'));

        $partial = (string) file_get_contents($this->root . '/engines/common/genesis-core/blueprints/content/source.yaml');
        self::assertStringContainsString('default: manual', $partial, 'New particles start with manual content.');
        foreach (['content/source', 'content/items', 'content/terms', 'content/ordering'] as $field) {
            self::assertFileExists($this->root . '/platforms/common/templates/forms/fields/' . $field . '.html.twig');
        }
    }

    public function testIconListsLoadOnEveryPlatform(): void
    {
        foreach (glob($this->root . '/src/classes/Genesis/Admin/Controller/Json/Icons/*.php') ?: [] as $file) {
            self::assertStringNotContainsString("defined('ABSPATH')", (string) file_get_contents($file), basename($file));
        }
    }
}
