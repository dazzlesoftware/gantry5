<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Gettext;

use Genesis\Component\Gettext\Gettext;
use PHPUnit\Framework\TestCase;

/**
 * The Gettext (.mo) parser: compiled translation files in both byte orders, the header entry,
 * several files with one parser, and files that are not (complete) .mo files.
 */
final class GettextTest extends TestCase
{
    /**
     * A compiled .mo file with the given translations (original => translation).
     *
     * @param array<string, string> $messages
     */
    private static function mo(array $messages, bool $bigEndian = false): string
    {
        $format = $bigEndian ? 'N' : 'V';
        $count = \count($messages);
        $originalsOffset = 28;
        $translationsOffset = $originalsOffset + 8 * $count;
        $stringsOffset = $translationsOffset + 8 * $count;

        $originals = $translations = $strings = '';
        $offset = $stringsOffset;
        foreach (array_keys($messages) as $original) {
            $originals .= pack($format . '2', \strlen((string) $original), $offset);
            $strings .= $original . "\0";
            $offset += \strlen((string) $original) + 1;
        }
        foreach ($messages as $translation) {
            $translations .= pack($format . '2', \strlen($translation), $offset);
            $strings .= $translation . "\0";
            $offset += \strlen($translation) + 1;
        }

        // Magic number, revision, count, offsets of the two tables, hash table size and offset.
        $header = pack($format . '7', 0x950412de, 0, $count, $originalsOffset, $translationsOffset, 0, $stringsOffset);

        return $header . $originals . $translations . $strings;
    }

    public function testParsesALittleEndianFile(): void
    {
        $parser = new Gettext();
        $items = $parser->parse(self::mo([
            '' => "Content-Type: text/plain; charset=UTF-8\n",
            'Hello' => 'Bonjour',
            'Read more' => 'Lire la suite',
            "Line\nbreak" => 'Ligne é',
        ]));

        self::assertSame(['Hello' => 'Bonjour', 'Read more' => 'Lire la suite', "Line\nbreak" => 'Ligne é'], $items, 'The header (empty original) is left out.');
        self::assertSame('V', $parser->endian);
    }

    public function testParsesABigEndianFile(): void
    {
        $parser = new Gettext();

        self::assertSame(['Yes' => 'Oui', 'No' => 'Non'], $parser->parse(self::mo(['Yes' => 'Oui', 'No' => 'Non'], true)));
        self::assertSame('N', $parser->endian);
    }

    public function testAnEmptyFile(): void
    {
        self::assertSame([], (new Gettext())->parse(self::mo([])));
    }

    public function testOneParserReadsSeveralFiles(): void
    {
        $parser = new Gettext();

        self::assertSame(['a' => 'b'], $parser->parse(self::mo(['a' => 'b'], true)));
        // Regression: the second file was read from where the first one ended (and in its byte order).
        self::assertSame(['c' => 'd'], $parser->parse(self::mo(['c' => 'd'])));
        self::assertSame(['e' => 'f'], $parser->parse(self::mo(['e' => 'f'], true)));
    }

    public function testTheOriginalZeroIsKept(): void
    {
        // Regression: "0" is a falsy string and was left out like the header.
        self::assertSame(['0' => 'zéro', '1' => 'un'], (new Gettext())->parse(self::mo(['0' => 'zéro', '1' => 'un'])));
    }

    public function testNotAGettextFile(): void
    {
        foreach (['', 'abc', 'Not a gettext file at all', "\0\0\0\0" . str_repeat("\0", 24)] as $string) {
            try {
                (new Gettext())->parse($string);
                self::fail('Not a .mo file: ' . json_encode($string));
            } catch (\Exception $e) {
                self::assertSame('Not a Gettext file (.mo)', $e->getMessage());
            }
        }
    }

    public function testTruncatedFiles(): void
    {
        $mo = self::mo(['Hello' => 'Bonjour', 'World' => 'Monde']);

        // Regression: a truncated file failed with a TypeError (or warnings) instead of an exception.
        // Header (28 bytes), tables (2 x 16 bytes), then the originals and the translations.
        foreach ([8 => 'header', 40 => 'tables', 62 => 'originals', \strlen($mo) - 3 => 'translations'] as $length => $part) {
            try {
                (new Gettext())->parse(substr($mo, 0, $length));
                self::fail("Truncated {$part}.");
            } catch (\Exception $e) {
                self::assertSame('Invalid Gettext file (.mo): the file is truncated', $e->getMessage(), $part);
            }
        }
    }
}
