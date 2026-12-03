<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\phpBB;

/**
 * The page phpBB rendered with a Genesis style, split into the part that belongs in Genesis' <head> and the
 * page body (loadable without phpBB).
 *
 * A Genesis style's overall_header.html ends its <head> content with the marker comment
 * `<!-- GENESIS:HEAD_END -->` (themes/<theme>/phpbb/template/overall_header.html). The marker is matched
 * without regard to case: styles made before the rename wrote `<!-- Genesis:HEAD_END -->`.
 */
final class RenderedPage
{
    /** @var string */
    public const MARKER = '<!-- GENESIS:HEAD_END -->';

    /**
     * @param string $rendered The whole page phpBB rendered (the "body" template handle).
     * @return array{head: string, body: string} Without a marker, everything is body.
     */
    public static function split(string $rendered): array
    {
        $pos = stripos($rendered, static::MARKER);
        if ($pos === false) {
            return ['head' => '', 'body' => $rendered];
        }

        return [
            'head' => \substr($rendered, 0, $pos),
            'body' => \substr($rendered, $pos + \strlen(static::MARKER)),
        ];
    }
}
