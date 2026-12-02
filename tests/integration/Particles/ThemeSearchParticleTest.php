<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Particles;

use Genesis\Component\Content\Block\HtmlBlock;
use Genesis\Framework\Platform;
use Genesis\Tests\Integration\Particles\Output\RenderedParticle;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * Search (theme particle): the form comes from the platform's site search capability
 * (Platform::searchForm()), not from branches on the platform name.
 *
 * The descriptions below are what the Joomla, WordPress and Grav platforms return
 * (src/platforms/<platform>/classes/Genesis/Framework/Platform.php); the markup they give is
 * the markup the templates had for that platform.
 *
 * @group theme-particles
 */
final class ThemeSearchParticleTest extends IntegrationTestCase
{
    private const JOOMLA = ['action' => '/index.php?option=com_search', 'method' => 'post', 'field' => 'searchword', 'type' => 'text', 'attributes' => ['size' => '30', 'maxlength' => '200'], 'hidden' => ['task' => 'search']];
    private const WORDPRESS = ['action' => 'https://example.com', 'method' => 'get', 'field' => 's', 'type' => 'search', 'role' => 'search'];
    private const GRAV = ['action' => 'https://example.com/search/query', 'method' => 'get', 'field' => 'searchfield', 'type' => 'text', 'client' => 'simplesearch', 'separator' => ':', 'min_length' => '3'];

    protected function tearDown(): void
    {
        Platform::$searchForm = null;
        parent::tearDown();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function themes(): iterable
    {
        foreach (glob(GENESIS_ROOT . '/themes/*/common/particles/search.html.twig') ?: [] as $template) {
            $theme = basename(dirname($template, 3));
            yield "{$theme}/search" => [$theme];
        }
    }

    /**
     * @dataProvider themes
     */
    public function testTheTemplateDoesNotBranchOnThePlatform(string $theme): void
    {
        $source = (string) file_get_contents(GENESIS_ROOT . "/themes/{$theme}/common/particles/search.html.twig");
        self::assertStringNotContainsString('genesis.platform.name', $source);
        self::assertDoesNotMatchRegularExpression('/\b(joomla|wordpress|grav)\.|\bconfig\.(plugins|system)\b/', $source, 'No platform globals: the platform describes its search.');
        self::assertStringContainsString('genesis.platform.searchForm()', $source);
    }

    /**
     * @dataProvider themes
     */
    public function testTheFormOfEachPlatform(string $theme): void
    {
        // No site search: no form and no script.
        [$out, $script] = $this->render($theme, null);
        self::assertSame(0, $out->count('//form | //input'), 'No search: no form.');
        self::assertSame('', $script);

        // A form the CMS handles (Joomla: POST to the search component, hidden task).
        [$out, $script] = $this->render($theme, self::JOOMLA);
        $form = $out->one('//form');
        self::assertSame('/index.php?option=com_search', $form->getAttribute('action'));
        self::assertSame('post', $form->getAttribute('method'));
        self::assertFalse($form->hasAttribute('role'));
        $input = $out->one('//form/input[@name="searchword"]');
        self::assertSame('text', $input->getAttribute('type'));
        self::assertSame('30', $input->getAttribute('size'));
        self::assertSame('200', $input->getAttribute('maxlength'));
        self::assertSame('search', $out->attr('//form/input[@type="hidden"][@name="task"]', 'value'));
        self::assertSame('', $script, 'The form submits: no script.');

        // WordPress: GET to the site URL with "s", role=search, no extra attributes.
        [$out] = $this->render($theme, self::WORDPRESS);
        $form = $out->one('//form');
        self::assertSame('https://example.com', $form->getAttribute('action'));
        self::assertSame('get', $form->getAttribute('method'));
        self::assertSame('search', $form->getAttribute('role'));
        $input = $out->one('//form/input[@name="s"]');
        self::assertSame('search', $input->getAttribute('type'));
        self::assertFalse($input->hasAttribute('size'));
        self::assertSame(0, $out->count('//input[@type="hidden"]'));

        // Grav SimpleSearch: a script opens action + separator + keywords.
        [$out, $script] = $this->render($theme, self::GRAV);
        $form = $out->one('//form[@name="search"][@data-simplesearch-form]');
        self::assertFalse($form->hasAttribute('action'));
        $input = $out->one('//form/input[@name="searchfield"]');
        self::assertSame('https://example.com/search/query', $input->getAttribute('data-search-input'));
        self::assertSame(':', $input->getAttribute('data-search-separator'));
        self::assertTrue($input->hasAttribute('required'));
        self::assertStringContainsString('document.forms["search"]["searchfield"]', $script);
        self::assertStringContainsString('input.value.length >= 3', $script);
    }

    /**
     * @param array<string, mixed>|null $search
     * @return array{RenderedParticle, string} the particle and its footer scripts
     */
    private function render(string $theme, ?array $search): array
    {
        Platform::$searchForm = $search;
        $renderer = $this->bootTheme('default', $theme);
        $block = $renderer->getContent(['type' => 'particle', 'subtype' => 'search', 'id' => 'search-1', 'attributes' => ['title' => 'Search', 'placeholder' => 'Keywords']]);
        $html = $block->toString();
        self::assertStringNotContainsString('Error</strong> while rendering', $html);
        $script = implode(' ', (new RenderedParticle('', $block, 'search-1'))->inlineScripts('footer'));

        return [new RenderedParticle($html, new HtmlBlock(), 'page'), $script];
    }
}
