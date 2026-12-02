<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Translator;

use Genesis\Framework\Translator;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * Translations of the administration and the engine (genesis-admin://translations/<language>/<section>.yaml).
 */
final class TranslatorTest extends IntegrationTestCase
{
    private Translator $translator;

    protected function setUp(): void
    {
        parent::setUp();

        // Test catalogs (languages the shared catalogs do not have), then the shared catalogs.
        $this->siteFile('admin/translations/fr/platform.yaml', "GENESIS_PLATFORM_HELLO: \"Bonjour %s, %d messages\"\nGANTRY5_PLATFORM_LEGACY: \"Ancienne clé\"\n");
        $this->siteFile('admin/translations/fr/genesis-core.yaml', "GENESIS_ENGINE_UNKNOWN_ERROR: \"Erreur inconnue\"\n");
        $this->siteFile('admin/translations/en/platform.yaml', "GENESIS_PLATFORM_HELLO: \"Hello %s, %d messages\"\nGANTRY5_PLATFORM_ONLY_LEGACY: \"Legacy\"\nGENESIS_PLATFORM_ENGLISH_ONLY: \"English\"\n");
        $root = str_replace('\\', '/', GENESIS_ROOT);
        $site = ltrim(substr(str_replace('\\', '/', $this->site), strlen($root)), '/');
        $this->genesis['locator']->addPath('genesis-admin', '', [$site . '/admin']);

        $this->translator = new Translator();
    }

    public function testActiveLanguage(): void
    {
        self::assertSame('en', $this->translator->active());
        self::assertSame('en', $this->translator->active('fr'));
        self::assertSame('fr', $this->translator->active());
        // No language: the active language is kept.
        self::assertSame('fr', $this->translator->active(''));
        self::assertSame('fr', $this->translator->active());
    }

    public function testTranslationWithArguments(): void
    {
        $this->translator->active('fr');

        self::assertSame('Bonjour Ana, 3 messages', $this->translator->translate('GENESIS_PLATFORM_HELLO', 'Ana', 3));
        // The "engine" section is the Genesis Core catalog.
        self::assertSame('Erreur inconnue', $this->translator->translate('GENESIS_ENGINE_UNKNOWN_ERROR'));
    }

    public function testRegionalLanguagesUseTheirLanguage(): void
    {
        $this->translator->active('fr-CA');

        self::assertSame('Erreur inconnue', $this->translator->translate('GENESIS_ENGINE_UNKNOWN_ERROR'));
    }

    public function testFallbacks(): void
    {
        $this->translator->active('fr');

        // Legacy GANTRY5_* keys of older language packs, in the active then the default language.
        self::assertSame('Ancienne clé', $this->translator->translate('GENESIS_PLATFORM_LEGACY'));
        self::assertSame('Legacy', $this->translator->translate('GENESIS_PLATFORM_ONLY_LEGACY'));
        // The default language.
        self::assertSame('English', $this->translator->translate('GENESIS_PLATFORM_ENGLISH_ONLY'));
        // Untranslated keys and other strings are returned as they are.
        self::assertSame('GENESIS_PLATFORM_MISSING_KEY', $this->translator->translate('GENESIS_PLATFORM_MISSING_KEY'));
        self::assertSame('Plain %s text', $this->translator->translate('Plain %s text'));
        self::assertSame('Plain x text', $this->translator->translate('Plain %s text', 'x'));

        $untranslated = $this->translator->untranslated();
        self::assertArrayHasKey('GENESIS_PLATFORM_MISSING_KEY', $untranslated['fr']['PLATFORM']);
        self::assertArrayHasKey('GANTRY5_PLATFORM_MISSING_KEY', $untranslated['en']['PLATFORM']);
    }
}
