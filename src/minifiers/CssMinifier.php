<?php

namespace compressor\minifiers;

/**
 * Conservative CSS minifier.
 *
 * Removes only comments, extra whitespace and redundant semicolons. It does not interpret rules or values,
 * so any CSS syntax passes through unchanged: nesting, @supports, @container, @layer, var(), color functions, etc.
 */
class CssMinifier
{

    /**
     * Tokens in the order they have to be tried. Strings, unquoted url() and escapes are copied as is.
     */
    const TOKENS = '~
        (?<comment>/\*.*?\*/)
        |(?<copy>
            "(?:[^"\\\\]|\\\\.)*+"
            |\'(?:[^\'\\\\]|\\\\.)*+\'
            |(?<![\w-])url\(\s*+(?!["\'])(?:[^)\\\\]|\\\\.)*+\)
            |\\\\[0-9a-f]{1,6}(?:\r\n|[ \t\r\n\f])?
            |\\\\.
        )
        |(?<space>[ \t\r\n\f]++)
        |(?<broken>/\*|["\'])
        |(?<text>[^\\\\"\'/ \t\r\n\f{};,>()!:uU]++|.)
        ~isxS';

    /**
     * @param string $css
     * @return string
     * @throws \RuntimeException if a comment or a string is not closed, or the source cannot be parsed.
     */
    public static function minify($css)
    {
        if (!preg_match_all(self::TOKENS, $css, $tokens, PREG_SET_ORDER) && $css !== '') {
            throw new \RuntimeException('Cannot parse CSS: ' . preg_last_error());
        }

        $output = '';
        $last = '';             // last character of the output, '' after an escape
        $space = false;         // whitespace is waiting for the next token
        $comment = false;       // a comment was removed right before the next token
        $semicolon = false;     // a semicolon is waiting for the next token

        foreach ($tokens as $token) {
            $text = $token[0];

            if (!empty($token['comment'])) {
                if (strpos($text, '/*!') !== 0) {
                    $comment = true;
                    continue;
                }
                // license comment
            } elseif (isset($token['space']) && $token['space'] !== '') {
                $space = true;
                continue;
            } elseif (isset($token['broken']) && $token['broken'] !== '') {
                throw new \RuntimeException('Unclosed comment or string in CSS.');
            } elseif ($text === ';') {
                // ";" is written later, because it is not needed before "}"
                $semicolon = $semicolon || $last !== '{';
                $space = $comment = false;
                continue;
            }

            if ($semicolon) {
                if ($text !== '}') {
                    $output .= ';';
                    $last = ';';
                }
                $semicolon = false;
                $space = $comment = false;
            }

            if ($output !== '') {
                if ($space) {
                    if (!self::isGlue($last, '{};,>(:') && !self::isGlue($text, '{},>)!')) {
                        $output .= ' ';
                    }
                } elseif ($comment && $last !== '' && !self::isGlue($last, '{};,>(:)') && !self::isGlue($text, '{},>)!')) {
                    // "a/**/b" are two tokens, without the comment they would become one
                    $output .= '/**/';
                }
            }

            $output .= $text;
            $last = isset($token['copy']) && $token['copy'] !== '' ? '' : substr($text, -1);
            $space = $comment = false;
        }

        return $semicolon ? $output . ';' : $output;
    }

    /**
     * @param string $char
     * @param string $chars characters that do not need whitespace next to them
     * @return bool
     */
    private static function isGlue($char, $chars)
    {
        return strlen($char) === 1 && strpos($chars, $char) !== false;
    }

}
