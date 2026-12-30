<?php

namespace App\Services;

/**
 * Removes comments and formatting whitespace from a chunk without touching
 * raw-text content, where whitespace and angle brackets are significant.
 */
class HtmlMinifierService
{
    /**
     * Elements whose inner text must survive byte for byte.
     */
    private const PROTECTED_PATTERN = '/<(script|style|pre|textarea)\b[^>]*>.*?<\/\1\s*>/is';

    private const COMMENT_PATTERN = '/<!--(?!\[if).*?-->/s';

    /**
     * Collapse only whitespace runs that contain a line break, so a single
     * space between inline tags keeps separating the surrounding words.
     */
    private const TAG_GAP_PATTERN = '/>\s*\n\s*</';

    public function minify(string $html): string
    {
        $blocks = [];

        $html = (string) preg_replace_callback(
            self::PROTECTED_PATTERN,
            function (array $match) use (&$blocks): string {
                $placeholder = "\x00BLOCK".count($blocks)."\x00";
                $blocks[$placeholder] = $match[0];

                return $placeholder;
            },
            $html,
        );

        $html = (string) preg_replace(self::COMMENT_PATTERN, '', $html);
        $html = trim((string) preg_replace(self::TAG_GAP_PATTERN, '><', $html));

        return $blocks === [] ? $html : strtr($html, $blocks);
    }
}
