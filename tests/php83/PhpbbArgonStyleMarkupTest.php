<?php

namespace Genesis\Tests\PHP83;

use PHPUnit\Framework\TestCase;

/**
 * Argon for phpBB: the style's templates and stylesheets inside a Genesis page.
 *
 * Found by the phpBB end-to-end tests and the review of their screenshots:
 * - prosilver's navigation bars were ARIA menu bars (role="menubar"/"menu"/"menuitem") whose <li> were neither
 *   menu items nor list items, and the Quick links toggle lost its only text at narrow widths (axe);
 * - their class, navbar, is also Bootstrap's: Bootstrap's flex .navbar shrank phpBB's bar to its content (phpBB
 *   then shortened the breadcrumbs to "B... Gen..."), and prosilver's .navbar colours landed on Genesis' menu;
 * - the header bar kept only the search box: an empty dark bar above it;
 * - <body id="phpbb" class="nojs ..."> was gone (Genesis renders <body>): phpBB's scripts and the theme's .hasjs,
 *   .rtl, ... rules had no element to work with;
 * - prosilver's element rules (ul, li, h1, a, button, ...) applied to the whole Genesis page.
 */
final class PhpbbArgonStyleMarkupTest extends TestCase
{
    private const STYLE = __DIR__ . '/../../themes/argon/phpbb';

    private function template(string $name): string
    {
        return (string) file_get_contents(self::STYLE . '/template/' . $name);
    }

    /** Template markup without Twig comments. */
    private function markup(string $name): string
    {
        return (string) preg_replace('/\{#.*?#\}/s', '', $this->template($name));
    }

    public function testTheNavigationBarsAreListsInNavigationLandmarks(): void
    {
        foreach (['navbar_header.html', 'navbar_footer.html', 'overall_footer.html'] as $name) {
            $markup = $this->markup($name);
            self::assertDoesNotMatchRegularExpression('/role="(menubar|menu|menuitem)"/', $markup, $name);
            self::assertDoesNotMatchRegularExpression('/class="navbar[" ]/', $markup, "{$name}: Bootstrap's .navbar");
        }

        $header = $this->markup('navbar_header.html');
        self::assertSame(2, substr_count($header, '<nav '), 'board links and breadcrumbs');
        self::assertStringContainsString('aria-label="{{ lang(\'GENESIS_PHPBB_NAV_BOARD\') }}"', $header);
        self::assertStringContainsString('aria-label="{{ lang(\'GENESIS_PHPBB_NAV_BREADCRUMBS\') }}"', $header);
        self::assertStringContainsString('<label for="keywords" class="sr-only">', $header);
        self::assertMatchesRegularExpression('/<a href="#" class="dropdown-trigger" role="button" aria-expanded="false" aria-controls="quick-links-dropdown">/', $header);

        $footer = $this->markup('navbar_footer.html');
        self::assertStringContainsString('aria-label="{{ lang(\'GENESIS_PHPBB_NAV_FOOTER\') }}"', $footer);

        // The extension provides the landmark names.
        $lang = (string) file_get_contents(__DIR__ . '/../../platforms/phpbb/genesis/language/en/genesis_frontend.php');
        foreach (['GENESIS_PHPBB_NAV_BOARD', 'GENESIS_PHPBB_NAV_BREADCRUMBS', 'GENESIS_PHPBB_NAV_FOOTER', 'GENESIS_PHPBB_MORE_LINKS'] as $key) {
            self::assertStringContainsString("'{$key}' =>", $lang);
        }
        $listener = (string) file_get_contents(__DIR__ . '/../../platforms/phpbb/genesis/event/listener.php');
        self::assertStringContainsString("'lang_set' => 'genesis_frontend'", $listener);
    }

    public function testThePageHasPhpbbsWrapperAndNoHeaderBar(): void
    {
        $header = $this->markup('overall_header.html');

        self::assertStringContainsString('<div id="phpbb" class="phpbb-page nojs notouch section-{SCRIPT_NAME} {S_CONTENT_DIRECTION} {BODY_CLASS}">', $header);
        self::assertStringNotContainsString('class="headerbar"', $header);
        self::assertStringNotContainsString('role="banner"', $header);
        self::assertStringNotContainsString('role="main"', $header);
        // The header bar's template events stay, for extensions.
        foreach (['overall_header_headerbar_before', 'overall_header_headerbar_after', 'overall_header_navbar_before'] as $event) {
            self::assertStringContainsString("<!-- EVENT {$event} -->", $header);
        }
        foreach (['overall_header_searchbox_before', 'overall_header_searchbox_after'] as $event) {
            self::assertStringContainsString("<!-- EVENT {$event} -->", $this->markup('navbar_header.html'));
        }

        $footer = $this->markup('overall_footer.html');
        self::assertStringNotContainsString('role="contentinfo"', $footer);
        self::assertMatchesRegularExpression('#</div>\{\# \#phpbb \(overall_header\.html\) \#\}#', $this->template('overall_footer.html'));
    }

    /**
     * Posting form (axe on posting.php): prosilver's option tabs had role="tablist" on a <div> around a plain <ul> and
     * role="tab" on links whose list items were list items; the topic icon radio buttons were named by an image
     * without alternative text (phpBB's default icons have none); the message field had no name.
     */
    public function testThePostingFormIsAccessible(): void
    {
        foreach (['posting_editor.html', 'mcp_topic.html'] as $name) {
            $markup = $this->markup($name);
            self::assertStringNotContainsString('role="tablist"', $markup, "{$name}: the script makes the tabs");
            self::assertStringNotContainsString('role="tab"', $markup, $name);
            self::assertMatchesRegularExpression('/<a href="#[a-z]+" data-subpanel="[a-z-]+" aria-controls="[a-z-]+">/', $markup, $name);
        }

        $editor = $this->markup('posting_editor.html');
        self::assertStringContainsString("{% set icon_name = topic_icon.ICON_ALT ?: topic_icon.ICON_IMG|split('/')|last|split('.')|first", $editor);
        self::assertStringContainsString('alt="{{ icon_name }}" title="{{ icon_name }}"', $editor);
        self::assertStringContainsString('aria-label="<!-- IF S_UCP_ACTION and not S_PRIVMSGS and not S_EDIT_DRAFT -->{L_SIGNATURE}<!-- ELSE -->{L_MESSAGE_BODY}<!-- ENDIF -->"', $editor);
        // Template events for extensions stay.
        foreach (['posting_editor_topic_icons_prepend', 'posting_editor_topic_icons_append', 'posting_editor_add_panel_tab', 'posting_editor_message_before'] as $event) {
            self::assertMatchesRegularExpression('/(<!-- EVENT|\{% EVENT) ' . $event . '\b/', $editor, $event);
        }
        self::assertStringContainsString('aria-label="{L_MESSAGE}"', $this->markup('quickreply_editor.html'));

        $script = $this->template('forum_fn.js');
        self::assertStringContainsString('subPanelTabs($childNodes);', $script);
        self::assertStringContainsString(".attr('role', 'presentation').parent('ul, ol').attr('role', 'tablist');", $script);
        self::assertStringContainsString("this.setAttribute('role', 'tab');", $script);
        self::assertStringContainsString("\$panel.attr({ role: 'tabpanel', 'aria-labelledby': this.id });", $script);
        self::assertStringContainsString("attr('aria-selected', panels[i] === showPanel ? 'true' : 'false')", $script);
        self::assertStringContainsString("'a[role=\"button\"], a[role=\"tab\"]'", $script);
    }

    /** The post links of the topic and post reviews (MCP, PM history) were named by MINI_POST, which only viewtopic.php sets. */
    public function testThePostLinksOfTheReviewsHaveAName(): void
    {
        $files = [
            'posting_topic_review.html' => 'topic_review_row',
            'posting_review.html' => 'post_review_row',
            'mcp_topic.html' => 'postrow',
            'ucp_pm_history.html' => 'history_row',
        ];
        foreach ($files as $name => $row) {
            $markup = $this->markup($name);
            self::assertStringNotContainsString("{{$row}.MINI_POST}", $markup, $name);
            self::assertStringContainsString("{{ {$row}.MINI_POST ?: lang('POST') }}", $markup, $name);
        }
    }

    /** Selects, checkboxes and radio buttons of the member list and UCP pages without a name (axe). */
    public function testTheMemberAndUcpFormControlsHaveNames(): void
    {
        $expected = [
            'memberlist_view.html' => ['<label for="memberlist-view-groups">', '<select name="g" id="memberlist-view-groups">'],
            'memberlist_search.html' => [
                '<select name="sd" aria-label="{L_SORT_DIRECTION}">',
                '<select name="joined_select" aria-label="{{ lang(\'GENESIS_PHPBB_COMPARISON\', lang(\'JOINED\')) }}">',
                '<select name="count_select" aria-label="{{ lang(\'GENESIS_PHPBB_COMPARISON\', lang(\'POSTS\')) }}">',
            ],
            'ucp_avatar_options.html' => ['<label for="avatar_driver">'],
            'ucp_prefs_personal.html' => ['<select name="dateoptions" id="dateoptions" aria-label="{L_BOARD_DATE_FORMAT}"'],
            'timezone_option.html' => ['aria-label="{L_SELECT_CURRENT_TIME}"'],
            'ucp_prefs_view.html' => ['<label id="view-topics-days">', "{{ S_POST_SORT_DIR|replace({'<select ': '<select aria-labelledby=\"view-posts-dir\" '}) }}"],
            'ucp_notifications.html' => ['aria-label="{{ notification_types.NAME|striptags }}{L_COLON} {notification_types.notification_methods.NAME}"'],
            'ucp_groups_membership.html' => ['aria-label="{leader.GROUP_NAME}"', 'aria-label="{nonmember.GROUP_NAME}"'],
            'ucp_pm_options.html' => ['<select name="full_move_to" aria-label="{L_MOVE_TO_FOLDER}">'],
            'ucp_main_subscribed.html' => ['<dl class="row-item" role="presentation">'],
        ];
        foreach ($expected as $name => $snippets) {
            foreach ($snippets as $snippet) {
                self::assertStringContainsString($snippet, $this->markup($name), $name);
            }
        }
        self::assertSame(6, substr_count($this->markup('ucp_prefs_view.html'), '|replace({\'<select \': \'<select aria-labelledby="view-'));

        $lang = (string) file_get_contents(__DIR__ . '/../../platforms/phpbb/genesis/language/en/genesis_frontend.php');
        self::assertStringContainsString("'GENESIS_PHPBB_COMPARISON' => '%s (comparison)'", $lang);
    }

    /**
     * Member list and team page: prosilver's white table header text (for its coloured list background) on Argon's
     * light table header was 1.15:1; prosilver's table text on its .bg3 rows (UCP notification groups) 4.25:1.
     */
    public function testTableHeadersAndSetApartRowsAreReadable(): void
    {
        $scss = (string) file_get_contents(self::STYLE . '/scss/_phpbb.scss');
        self::assertMatchesRegularExpression('/\.forumbg table\.table1 thead th \{\s*background: \$navigation-background;\s*color: \$navigation-text-color;/', $scss);
        self::assertMatchesRegularExpression('/table\.table1 tr\.bg3 td \{\s*color: \$base-text-color;/', $scss);
        $css = (string) file_get_contents(self::STYLE . '/css-compiled/argon-phpbb.css');
        self::assertStringContainsString('#phpbb .forumbg table.table1 thead th {', $css);
        self::assertStringContainsString('#phpbb table.table1 tr.bg3 td {', $css);
    }

    public function testTheThemeStylesheetsApplyToPhpbbsPageOnly(): void
    {
        foreach (glob(self::STYLE . '/theme/*.css') as $file) {
            $name = basename($file);
            if ($name === 'stylesheet.css') {
                continue;
            }
            $css = (string) preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents($file));
            // Strip at-rule preludes; every selector list is followed by a block.
            preg_match_all('/(?:^|[{};])\s*([^{};@]+)\{/', $css, $matches);
            foreach ($matches[1] as $list) {
                foreach (explode(',', $list) as $selector) {
                    $selector = trim($selector);
                    if ($selector === '' || preg_match('/^(from|to|\d+%)$/', $selector)) {
                        continue;
                    }
                    self::assertMatchesRegularExpression(
                        '/^(:where\(#phpbb[^)]*\)|#phpbb\b|html\b|body\b)/',
                        $selector,
                        "{$name}: {$selector}"
                    );
                }
            }
            self::assertStringNotContainsString('.navbar', str_replace('.phpbb-navbar', '', $css), $name);
        }
    }
}
