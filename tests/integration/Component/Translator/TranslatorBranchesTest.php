<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Translator;

use Genesis\Component\Translator\Translator;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * Translator: GENESIS_<SECTION>_<CODE> keys from genesis-admin://translations/<language>/<section>.yaml,
 * with the default language, the base language (fr for fr-CA) and the legacy GANTRY5_* keys as
 * fallbacks.
 */
final class TranslatorBranchesTest extends IntegrationTestCase
{
    private Translator $translator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->siteFile('admin/translations/en/test.yaml', "GENESIS_TEST_HELLO: \"Hello %s\"\nGENESIS_TEST_ENGLISH: \"English only\"\nGANTRY5_TEST_LEGACY: \"Legacy key\"\n");
        $this->siteFile('admin/translations/en/other.yaml', "GENESIS_OTHER_KEY: \"Other section\"\n");
        $this->siteFile('admin/translations/en/genesis-core.yaml', "GENESIS_ENGINE_TITLE: \"Engine title\"\n");
        $this->siteFile('admin/translations/fr/test.yaml', "GENESIS_TEST_HELLO: \"Bonjour %s\"\n");
        $this->siteFile('admin/translations/fr-CA/other.yaml', "GENESIS_OTHER_KEY: \"Autre section\"\n");

        $this->genesis['locator']->addPath('genesis-admin', '', [substr($this->site, strlen(GENESIS_ROOT) + 1) . '/admin']);

        $this->translator = new Translator();
    }

    /**
     * Strings that are not translation keys are only formatted.
     */
    public function testPlainStrings(): void
    {
        self::assertSame('Plain text', $this->translator->translate('Plain text'));
        self::assertSame('Plain 2', $this->translator->translate('Plain %d', 2));
        self::assertSame('GENESIS_SHORT', $this->translator->translate('GENESIS_SHORT'));
        self::assertSame([], $this->translator->untranslated());
    }

    /**
     * Keys of the default language, with arguments; the engine section is genesis-core.
     */
    public function testDefaultLanguage(): void
    {
        self::assertSame('Hello World', $this->translator->translate('GENESIS_TEST_HELLO', 'World'));
        self::assertSame('English only', $this->translator->translate('GENESIS_TEST_ENGLISH'));
        self::assertSame('Other section', $this->translator->translate('GENESIS_OTHER_KEY'));
        self::assertSame('Engine title', $this->translator->translate('GENESIS_ENGINE_TITLE'));
        // Legacy catalogs: GENESIS_* falls back to GANTRY5_*.
        self::assertSame('Legacy key', $this->translator->translate('GENESIS_TEST_LEGACY'));
    }

    /**
     * The active language first, then the base language, then the default one.
     */
    public function testActiveLanguage(): void
    {
        self::assertSame('en', $this->translator->active('fr-CA'));
        self::assertSame('fr-CA', $this->translator->active());
        self::assertSame('fr-CA', $this->translator->active(null));

        // fr-CA has its own file for "other", the "test" section comes from fr.
        self::assertSame('Autre section', $this->translator->translate('GENESIS_OTHER_KEY'));
        self::assertSame('Bonjour Monde', $this->translator->translate('GENESIS_TEST_HELLO', 'Monde'));
        self::assertSame('English only', $this->translator->translate('GENESIS_TEST_ENGLISH'));

        // A language without files.
        $this->translator->active('de');
        self::assertSame('Hello Welt', $this->translator->translate('GENESIS_TEST_HELLO', 'Welt'));
    }

    /**
     * Missing keys stay as they are and are listed per language and section.
     */
    public function testUntranslatedKeys(): void
    {
        self::assertSame('GENESIS_TEST_MISSING', $this->translator->translate('GENESIS_TEST_MISSING'));
        self::assertSame('GENESIS_NOSECTION_MISSING_KEY', $this->translator->translate('GENESIS_NOSECTION_MISSING_KEY'));

        $untranslated = $this->translator->untranslated();
        self::assertArrayHasKey('GENESIS_TEST_MISSING', $untranslated['en']['TEST']);
        self::assertArrayHasKey('GANTRY5_TEST_MISSING', $untranslated['en']['TEST']);
        self::assertArrayHasKey('GENESIS_NOSECTION_MISSING_KEY', $untranslated['en']['NOSECTION']);
    }
}
