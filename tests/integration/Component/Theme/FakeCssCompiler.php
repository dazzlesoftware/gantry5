<?php

declare(strict_types=1);

namespace Genesis\Tests\Integration\Component\Theme;

use Genesis\Component\Stylesheet\ScssCompiler;

/**
 * A theme CSS compiler (configuration.css.compiler of theme.yaml) that compiles nothing
 * and reports fixed warnings per outline, as ThemeTrait::updateCss() collects them.
 */
final class FakeCssCompiler extends ScssCompiler
{
    /** @var array<string, array<string, list<string>>> outline => file => warnings */
    public static array $outlineWarnings = [];

    /** @var list<string> outlines compiled, in order */
    public static array $compiled = [];

    /** @var list<array<string, mixed>> variables given per compilation */
    public static array $variablesUsed = [];

    private string $outline = 'default';

    public function setConfiguration(?string $configuration = null): static
    {
        $this->outline = $configuration ?? $this->outline;

        return parent::setConfiguration($configuration);
    }

    public function compileAll(): static
    {
        self::$compiled[] = $this->outline;
        self::$variablesUsed[] = $this->getVariables();
        $this->warnings = self::$outlineWarnings[$this->outline] ?? [];

        return $this;
    }
}
