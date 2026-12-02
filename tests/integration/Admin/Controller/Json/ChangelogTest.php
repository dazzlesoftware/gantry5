<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Admin\Controller\Json;

use Genesis\Tests\Integration\Support\DrivesAdmin;
use Genesis\Tests\Integration\Support\IntegrationTestCase;
use Genesis\Tests\Integration\Support\RendersAdmin;

/**
 * The changelog modal (Json\Changelog, POST changelog): downloads CHANGELOG.md of the
 * installed version from GitHub and shows that version's section. The download is
 * served by a fake https:// stream wrapper (no network): Remote\Response uses
 * file_get_contents() when allow_url_fopen is on.
 */
final class ChangelogTest extends IntegrationTestCase
{
    use RendersAdmin;
    use DrivesAdmin;

    private const CHANGELOG = <<<'MD'
# 1.1.0

## Particles

1. [Common](#common)

   - Added the Foo particle (#12), thanks @alice!

## 09/01/2026

1. [Joomla](#joomla)

   - Fixed a Joomla <b>issue</b>.

# 1.0.0

## 08/28/2026

1. [Common](#common)

   - First release.
MD;

    protected function setUp(): void
    {
        if (!preg_match('/1|yes|on|true/i', (string) ini_get('allow_url_fopen'))) {
            self::markTestSkipped('allow_url_fopen is off: Remote\Response would download with cURL, which the test cannot intercept.');
        }

        parent::setUp();

        FakeHttpsStream::$files = [];
        FakeHttpsStream::$requested = [];
        stream_wrapper_unregister('https');
        stream_wrapper_register('https', FakeHttpsStream::class);
    }

    protected function tearDown(): void
    {
        stream_wrapper_restore('https');

        parent::tearDown();
    }

    public function testShowsTheWholeSectionOfTheVersion(): void
    {
        $this->requireParsedown();
        FakeHttpsStream::$files['https://raw.githubusercontent.com/dazzlesoftware/gantry5/1.1.0/CHANGELOG.md'] = self::CHANGELOG;
        $this->bootTheme();

        $json = $this->adminJson('POST', 'changelog', ['version' => '1.1.0']);
        self::assertTrue($json['success']);
        self::assertSame(['https://raw.githubusercontent.com/dazzlesoftware/gantry5/1.1.0/CHANGELOG.md'], FakeHttpsStream::$requested);

        $changelog = $this->changelog($json['html']);
        self::assertStringContainsString('<h1>1.1.0</h1>', $changelog);
        // Every subsection of the version, not only the first one.
        self::assertStringContainsString('<h2>Particles</h2>', $changelog);
        self::assertStringContainsString('Added the Foo particle', $changelog);
        self::assertStringContainsString('<h2>09/01/2026</h2>', $changelog);
        self::assertStringContainsString('Fixed a Joomla', $changelog);
        // Not the other versions.
        self::assertStringNotContainsString('1.0.0', $changelog);
        self::assertStringNotContainsString('First release', $changelog);

        // Issues, contributors and platforms are linked.
        self::assertStringContainsString('<a target="_blank" rel="noopener" href="https://github.com/dazzlesoftware/gantry5/issues/12">#12</a>', $changelog);
        self::assertStringContainsString('<a target="_blank" rel="noopener" href="https://github.com/alice">@alice</a>', $changelog);
        self::assertStringContainsString('<a href="#common"><i class="fa fa-share-alt" aria-hidden="true"></i> Common</a>', $changelog);
        self::assertStringContainsString('<a href="#joomla"><i class="fa fa-joomla" aria-hidden="true"></i> Joomla</a>', $changelog);

        // Links to the file on GitHub.
        $xpath = $this->xpath($json['html']);
        self::assertSame('https://raw.githubusercontent.com/dazzlesoftware/gantry5/1.1.0/CHANGELOG.md', $xpath->evaluate('string(//a[i[contains(@class, "fa-github")]]/@href)'));
        self::assertSame('https://github.com/dazzlesoftware/gantry5/blob/develop/CHANGELOG.md', $xpath->evaluate('string(//a[i[contains(@class, "fa-globe")]]/@href)'));
    }

    public function testTheLastVersionOfADevelopmentBuild(): void
    {
        $this->requireParsedown();
        FakeHttpsStream::$files['https://raw.githubusercontent.com/dazzlesoftware/gantry5/develop/CHANGELOG.md'] = self::CHANGELOG;
        FakeHttpsStream::$files['https://raw.githubusercontent.com/dazzlesoftware/gantry5/feature-x/CHANGELOG.md'] = str_replace('1.1.0', '1.2.0', self::CHANGELOG);
        $this->bootTheme();

        // Source checkout: the develop branch, its first section.
        $changelog = $this->changelog($this->adminJson('POST', 'changelog', ['version' => '@version@'])['html']);
        self::assertStringContainsString('<h1>1.1.0</h1>', $changelog);
        self::assertStringNotContainsString('First release', $changelog);

        // Development package of a branch.
        $this->nextRequest();
        $changelog = $this->changelog($this->adminJson('POST', 'changelog', ['version' => 'dev-feature-x'])['html']);
        self::assertStringContainsString('<h1>1.2.0</h1>', $changelog);
    }

    public function testVersionsAreMatchedLiterally(): void
    {
        $this->requireParsedown();
        // "1.0.0" must not match "1x0x0": the version is not a regular expression.
        FakeHttpsStream::$files['https://raw.githubusercontent.com/dazzlesoftware/gantry5/1.0.0/CHANGELOG.md'] = "# 1x0x0\n\n- Wrong\n\n" . self::CHANGELOG;
        $this->bootTheme();

        $changelog = $this->changelog($this->adminJson('POST', 'changelog', ['version' => '1.0.0'])['html']);
        self::assertStringContainsString('First release', $changelog);
        self::assertStringNotContainsString('Wrong', $changelog);
    }

    public function testUnknownVersion(): void
    {
        FakeHttpsStream::$files['https://raw.githubusercontent.com/dazzlesoftware/gantry5/9.9.9/CHANGELOG.md'] = self::CHANGELOG;
        $this->bootTheme();

        $changelog = $this->changelog($this->adminJson('POST', 'changelog', ['version' => '9.9.9'])['html']);
        self::assertSame('No changelog for version <strong>9.9.9</strong> was found.', $changelog);

        // The version is shown as text.
        FakeHttpsStream::$files['https://raw.githubusercontent.com/dazzlesoftware/gantry5/<b>x/CHANGELOG.md'] = self::CHANGELOG;
        $this->nextRequest();
        $changelog = $this->changelog($this->adminJson('POST', 'changelog', ['version' => '<b>x'])['html']);
        self::assertSame('No changelog for version <strong>&lt;b&gt;x</strong> was found.', $changelog);
    }

    public function testDownloadErrorsAndMissingVersion(): void
    {
        $this->bootTheme();
        // GitHub cannot be reached: the modal says so and links to the changelog on GitHub.
        $json = $this->adminJson('POST', 'changelog', ['version' => '1.1.0']);
        self::assertTrue($json['success']);
        self::assertStringContainsString('could not be downloaded from GitHub', $this->changelog($json['html']));
        self::assertSame('https://raw.githubusercontent.com/dazzlesoftware/gantry5/1.1.0/CHANGELOG.md', $this->xpath($json['html'])->evaluate('string(//a[i[contains(@class, "fa-github")]]/@href)'));
        self::assertSame('https://github.com/dazzlesoftware/gantry5/blob/develop/CHANGELOG.md', $this->xpath($json['html'])->evaluate('string(//a[i[contains(@class, "fa-globe")]]/@href)'));

        $this->nextRequest();
        $this->assertAdminError(400, 'POST', 'changelog', [], 'json', 'Version');
        self::assertSame(['https://raw.githubusercontent.com/dazzlesoftware/gantry5/1.1.0/CHANGELOG.md'], FakeHttpsStream::$requested, 'Nothing is downloaded without a version.');

        $this->nextRequest();
        $this->assertAdminError(404, 'GET', 'changelog', ['version' => '1.1.0'], 'json');

        // An empty download is not a changelog either.
        $this->nextRequest();
        FakeHttpsStream::$files['https://raw.githubusercontent.com/dazzlesoftware/gantry5/1.0.0/CHANGELOG.md'] = '';
        $json = $this->adminJson('POST', 'changelog', ['version' => '1.0.0']);
        self::assertStringContainsString('could not be downloaded from GitHub', $this->changelog($json['html']));
    }

    /**
     * The changelog is Markdown (erusev/parsedown).
     */
    private function requireParsedown(): void
    {
        try {
            class_exists(\Parsedown::class);
        } catch (\Exception $e) {
            // A deprecation raised inside the library (erusev/parsedown on PHP 8.4+): fixed by updating it.
            if (str_contains(str_replace('\\', '/', $e->getFile()), '/vendor/')) {
                self::markTestIncomplete('Parsedown: library deprecation on PHP ' . PHP_VERSION . ': ' . $e->getMessage());
            }
            throw $e;
        }
    }

    private function changelog(string $html): string
    {
        self::assertSame(1, preg_match('|<div id="g-changelog">\s*(.*?)\s*</div>\s*<div class="g-modal-actions|s', $html, $match), 'Changelog block');

        return $match[1];
    }

    private function xpath(string $html): \DOMXPath
    {
        $document = new \DOMDocument();
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>');
        libxml_clear_errors();

        return new \DOMXPath($document);
    }
}

/**
 * Serves FakeHttpsStream::$files for https:// URLs (file_get_contents() only).
 */
final class FakeHttpsStream
{
    /** @var array<string, string> */
    public static array $files = [];
    /** @var list<string> */
    public static array $requested = [];

    /** @var resource|null */
    public $context;
    private string $data = '';
    private int $position = 0;

    public function stream_open(string $path, string $mode, int $options, ?string &$opened): bool
    {
        self::$requested[] = $path;
        if (!isset(self::$files[$path])) {
            return false;
        }
        $this->data = self::$files[$path];

        return true;
    }

    public function stream_read(int $count): string
    {
        $chunk = substr($this->data, $this->position, $count);
        $this->position += \strlen($chunk);

        return $chunk;
    }

    public function stream_eof(): bool
    {
        return $this->position >= \strlen($this->data);
    }

    public function stream_stat(): array
    {
        return ['size' => \strlen($this->data)];
    }

    public function stream_set_option(int $option, int $arg1, ?int $arg2): bool
    {
        return false;
    }
}
