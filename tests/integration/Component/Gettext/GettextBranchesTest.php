<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Gettext;

use Genesis\Component\Gettext\Gettext;
use PHPUnit\Framework\TestCase;

/**
 * Gettext reads the translations of a compiled .mo file (little and big endian).
 */
final class GettextBranchesTest extends TestCase
{
    /**
     * @return array<string,array{string}>
     */
    public static function endians(): array
    {
        return ['little endian' => ['V'], 'big endian' => ['N']];
    }

    /**
     * Every translation by its original string; the header entry (empty original) is left out.
     *
     * @dataProvider endians
     */
    public function testParse(string $endian): void
    {
        $translations = [
            '' => "Content-Type: text/plain; charset=UTF-8\n",
            'Cancel' => 'Annuler',
            'Save' => 'Enregistrer',
        ];

        $gettext = new Gettext();
        self::assertSame(['Cancel' => 'Annuler', 'Save' => 'Enregistrer'], $gettext->parse(self::mo($translations, $endian)));
        self::assertSame($endian, $gettext->endian);
    }

    public function testEmptyCatalog(): void
    {
        self::assertSame([], (new Gettext())->parse(self::mo([], 'V')));
    }

    /**
     * @return array<string,array{string}>
     */
    public static function invalidFiles(): array
    {
        return [
            'empty' => [''],
            'too short' => ["\xde\x12"],
            'other file' => ['<?php echo "not a catalog";'],
        ];
    }

    /**
     * @dataProvider invalidFiles
     */
    public function testInvalidFiles(string $content): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Not a Gettext file (.mo)');

        (new Gettext())->parse($content);
    }

    /**
     * Builds a .mo file: header, table of the originals, table of the translations, strings.
     *
     * @param array<string,string> $translations
     */
    private static function mo(array $translations, string $endian): string
    {
        ksort($translations, SORT_STRING);
        $count = count($translations);
        $originalsOffset = 28;
        $translationsOffset = $originalsOffset + 8 * $count;
        $stringsOffset = $translationsOffset + 8 * $count;

        $originals = $translated = $strings = '';
        foreach (array_keys($translations) as $original) {
            $original = (string) $original;
            $originals .= pack($endian . '2', strlen($original), $stringsOffset + strlen($strings));
            $strings .= $original . "\0";
        }
        foreach ($translations as $translation) {
            $translated .= pack($endian . '2', strlen($translation), $stringsOffset + strlen($strings));
            $strings .= $translation . "\0";
        }

        return pack($endian . '7', 0x950412de, 0, $count, $originalsOffset, $translationsOffset, 0, 0) . $originals . $translated . $strings;
    }
}
