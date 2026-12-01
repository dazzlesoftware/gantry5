<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Stylesheet;

use Genesis\Component\Stylesheet\ScssCompiler;
use Genesis\Tests\Integration\Support\IntegrationTestCase;

/**
 * Style settings become SCSS variables. Regression: Lucida saved colours as "#FFFFFF;", and
 * one value the SCSS parser rejects ("expected ")"") stopped the whole theme stylesheet from
 * compiling, so every page of the site failed.
 */
final class ScssVariablesTest extends IntegrationTestCase
{
    public function testInvalidStyleValuesDoNotBreakTheStylesheet(): void
    {
        $this->bootTheme();
        $compiler = new ScssCompiler();
        $variables = new \ReflectionProperty($compiler, 'variables');
        $variables->setValue($compiler, [
            'accent-color' => '#336699',
            'text-color' => '#FFFFFF;',
            'broken-value' => '((#fff',
            'font-size' => '1rem',
        ]);

        $encoded = $compiler->getVariables(true);

        self::assertSame(['accent-color', 'text-color', 'font-size'], array_keys($encoded), 'Invalid values are left out (the SCSS default applies).');
        self::assertSame(['accent-color' => '#336699', 'text-color' => '#FFFFFF;', 'broken-value' => '((#fff', 'font-size' => '1rem'], $compiler->getVariables(), 'The settings themselves are unchanged.');
        $warnings = $compiler->getWarnings();
        self::assertCount(1, $warnings['variables'] ?? []);
        self::assertStringContainsString('broken-value', $warnings['variables'][0]);
    }
}
