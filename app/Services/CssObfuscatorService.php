<?php

namespace App\Services;

/**
 * Rewrites utility class names to seed-derived hashes in both the chunks and
 * the compiled stylesheet, so copied markup no longer exposes the Tailwind
 * vocabulary that anti-fraud systems match on.
 *
 * Classes prefixed with `js-` are never renamed: client-side scripts select
 * them by name.
 */
class CssObfuscatorService
{
    /**
     * `class` attributes only: lookbehind skips `data-class`, `:class` and
     * `x-bind:class`, whose values are bindings rather than class lists.
     */
    private const CLASS_ATTRIBUTE_PATTERN = '/(?<![\w:-])class\s*=\s*(["\'])(.*?)\1/s';

    private const JS_HOOK_PREFIX = 'js-';

    /**
     * @param  array<int, string>  $chunks
     * @return array{chunks: array<int, string>, css: string, map: array<string, string>}
     */
    public function obfuscate(array $chunks, string $css, string $seed): array
    {
        $classes = $this->extractClasses($chunks);

        if ($classes === []) {
            return ['chunks' => $chunks, 'css' => $css, 'map' => []];
        }

        $map = $this->buildMap($classes, $seed);

        $obfuscatedChunks = array_map(
            fn (string $html): string => $this->replaceInHtml($html, $map),
            $chunks,
        );

        return [
            'chunks' => $obfuscatedChunks,
            'css' => $this->replaceInCss($css, $map),
            'map' => $map,
        ];
    }

    /**
     * @param  array<int, string>  $chunks
     * @return list<string>
     */
    private function extractClasses(array $chunks): array
    {
        $unique = [];

        foreach ($chunks as $html) {
            if (! preg_match_all(self::CLASS_ATTRIBUTE_PATTERN, $html, $matches)) {
                continue;
            }

            foreach ($matches[2] as $classList) {
                foreach ($this->tokens($classList) as $token) {
                    if ($this->isObfuscatable($token)) {
                        $unique[$token] = true;
                    }
                }
            }
        }

        return array_keys($unique);
    }

    /**
     * @param  list<string>  $classes
     * @return array<string, string>
     */
    private function buildMap(array $classes, string $seed): array
    {
        $map = [];
        $used = [];

        foreach ($classes as $class) {
            $attempt = 0;

            do {
                $hash = substr(hash('sha256', "{$seed}:{$class}:{$attempt}"), 0, 6);
                // A CSS class name must start with a letter to stay unescaped.
                $short = 'c'.$hash;
                $attempt++;
            } while (isset($used[$short]));

            $used[$short] = true;
            $map[$class] = $short;
        }

        return $map;
    }

    /**
     * @param  array<string, string>  $map
     */
    private function replaceInHtml(string $html, array $map): string
    {
        return (string) preg_replace_callback(
            self::CLASS_ATTRIBUTE_PATTERN,
            function (array $match) use ($map): string {
                $quote = $match[1];
                $replaced = array_map(
                    fn (string $token): string => $map[$token] ?? $token,
                    $this->tokens($match[2]),
                );

                return 'class='.$quote.implode(' ', $replaced).$quote;
            },
            $html,
        );
    }

    /**
     * @param  array<string, string>  $map
     */
    private function replaceInCss(string $css, array $map): string
    {
        // Longest first, so `hover:bg-red-700` wins over `bg-red-700`.
        $sorted = $map;
        uksort($sorted, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        foreach ($sorted as $original => $replacement) {
            $pattern = '/\.'.preg_quote($this->escapeCssSelector($original), '/').'(?![a-zA-Z0-9_-]|\\\\)/';

            $css = (string) preg_replace($pattern, '.'.$replacement, $css);
        }

        return $css;
    }

    /**
     * Reproduce the escaping Tailwind emits for utility selectors.
     *
     * Leading digits are written as a hexadecimal escape with a trailing
     * space (`2xl:flex` becomes `\32 xl\:flex`), and every other character
     * outside `[a-zA-Z0-9_-]` is backslash-escaped.
     */
    private function escapeCssSelector(string $class): string
    {
        $prefix = '';

        if (preg_match('/^([0-9])(.*)$/s', $class, $matches)) {
            $prefix = '\\3'.$matches[1].' ';
            $class = $matches[2];
        }

        $escaped = (string) preg_replace('/([^a-zA-Z0-9_-])/', '\\\\$1', $class);

        return $prefix.$escaped;
    }

    /**
     * @return list<string>
     */
    private function tokens(string $classList): array
    {
        return array_values(array_filter(
            preg_split('/\s+/', trim($classList)) ?: [],
            static fn (string $token): bool => $token !== '',
        ));
    }

    private function isObfuscatable(string $token): bool
    {
        return $token !== '' && ! str_starts_with($token, self::JS_HOOK_PREFIX);
    }
}
