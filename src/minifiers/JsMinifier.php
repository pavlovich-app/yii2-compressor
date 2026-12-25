<?php

namespace compressor\minifiers;

/**
 * Conservative JavaScript minifier.
 *
 * Removes only comments and whitespace, the code itself (names, values, semicolons) is never changed.
 * A line break is dropped only where automatic semicolon insertion cannot depend on it.
 */
class JsMinifier
{

    const SPACE = '~\G(?:[ \t\r\n\f\v]++|//[^\r\n]*+|/\*.*?\*/)~s';
    const STRING = '~\G(?:"(?:[^"\\\\\r\n]|\\\\(?:\r\n|.))*+"|\'(?:[^\'\\\\\r\n]|\\\\(?:\r\n|.))*+\')~s';
    const REGEX = '~\G/(?:[^/\\\\\[\r\n]|\\\\[^\r\n]|\[(?:[^\]\\\\\r\n]|\\\\[^\r\n])*+\])++/[\w$]*+~';
    const WORD = '~\G[\w$\\\\#@\x80-\xff]++~';
    const PUNCTUATOR = '~\G(?:\+\+|--|=>|.)~s';

    /** Part of a template string up to the closing quote or the next "${" */
    const TEMPLATE = '~\G(?:[^`\\\\$]|\\\\.|\$(?!\{))*+(?:`|\$\{)~s';

    /** Keywords after which "/" starts a regular expression */
    const BEFORE_REGEX = ['return', 'typeof', 'case', 'do', 'else', 'in', 'instanceof', 'new', 'void', 'delete', 'throw', 'yield', 'await'];

    /** Keywords after which "{" starts a block */
    const BEFORE_BLOCK = ['do', 'else', 'try', 'finally'];

    /**
     * @param string $js
     * @return string
     * @throws \RuntimeException if the source cannot be parsed.
     */
    public static function minify($js)
    {
        $length = strlen($js);
        $offset = 0;
        $output = '';
        $space = $newline = false;  // what stood between the previous token and the next one
        $last = '';                 // previous token
        $type = '';                 // its type: word, string, regex, punctuator
        $keyword = false;           // whether the previous word is not a property name, as in "a.return"
        $regexAllowed = true;       // whether "/" after the previous token starts a regular expression
        $stack = [];                // open brackets: [bracket, whether "/" after the closing one starts a regular expression]

        while ($offset < $length) {
            if (preg_match(self::SPACE, $js, $match, 0, $offset)) {
                $text = $match[0];
                $offset += strlen($text);
                $space = true;
                $newline = $newline || strpbrk($text, "\r\n") !== false;

                // License and conditional comments
                if (strpos($text, '/*!') === 0 || strpos($text, '/*@') === 0) {
                    $output .= $text;
                }
                continue;
            }

            $char = $js[$offset];
            $isRegex = $wasKeyword = false;

            if ($char === '"' || $char === "'") {
                $token = self::match(self::STRING, $js, $offset);
                $nextType = 'string';
            } elseif ($char === '`') {
                $token = '`' . self::match(self::TEMPLATE, $js, $offset + 1);
                $nextType = 'string';
            } elseif ($char === '/' && $regexAllowed) {
                $token = self::match(self::REGEX, $js, $offset);
                $nextType = 'regex';
            } elseif (preg_match(self::WORD, $js, $match, 0, $offset)) {
                $token = $match[0];
                $nextType = 'word';
                $wasKeyword = $last !== '.';
            } else {
                $token = self::match(self::PUNCTUATOR, $js, $offset);
                $nextType = 'punctuator';

                if ($token === '(') {
                    $stack[] = ['(', $keyword && in_array($last, ['if', 'while', 'for', 'with'], true)];
                } elseif ($token === '[') {
                    $stack[] = ['[', false];
                } elseif ($token === '{') {
                    $stack[] = ['{', self::isBlock($last, $type, $keyword)];
                } elseif ($token === ')' || $token === ']' || $token === '}') {
                    $open = array_pop($stack);
                    if ($open === null || strpos('()[]{}', $open[0] . $token) === false) {
                        if ($open === null || $open[0] !== '${' || $token !== '}') {
                            throw new \RuntimeException("Unexpected $token at position $offset");
                        }
                        // The expression in "${...}" is over, the template string goes on
                        $token = '}' . self::match(self::TEMPLATE, $js, $offset + 1);
                        $nextType = 'string';
                    } else {
                        $isRegex = $open[1];
                    }
                } else {
                    $isRegex = $token !== '++' && $token !== '--';
                }
            }

            if ($nextType === 'word') {
                $isRegex = $wasKeyword && in_array($token, self::BEFORE_REGEX, true);
            } elseif ($nextType === 'string' && substr($token, -2) === '${' && $char !== '"' && $char !== "'") {
                $stack[] = ['${', false];
                $isRegex = true;
            } elseif ($nextType === 'punctuator' && ($token === '(' || $token === '[' || $token === '{')) {
                $isRegex = true;
            }

            if ($output !== '' && $space && $last !== '') {
                if ($newline && !self::isNewlineRedundant($last, $type, $token, $nextType, $js, $offset)) {
                    $output .= "\n";
                } elseif (self::isSpaceRequired($last, $type, $token, $nextType)) {
                    $output .= ' ';
                }
            }

            $output .= $token;
            $offset += strlen($token);
            $last = $token;
            $type = $nextType;
            $keyword = $wasKeyword;
            $regexAllowed = $isRegex;
            $space = $newline = false;
        }

        if ($stack) {
            throw new \RuntimeException('Unclosed ' . end($stack)[0]);
        }

        return $output;
    }

    /**
     * @param string $pattern
     * @param string $js
     * @param int $offset
     * @return string
     */
    private static function match($pattern, $js, $offset)
    {
        if (!preg_match($pattern, $js, $match, 0, $offset)) {
            throw new \RuntimeException("Cannot parse JavaScript at position $offset");
        }

        return $match[0];
    }

    /**
     * Whether "{" after the token opens a block or a body, and not an object.
     */
    private static function isBlock($last, $type, $keyword)
    {
        if ($type === 'word') {
            return !$keyword || !in_array($last, self::BEFORE_REGEX, true) || in_array($last, self::BEFORE_BLOCK, true);
        }

        return $type === '' || ($type === 'punctuator' && in_array($last, [')', ';', '{', '}', '=>'], true));
    }

    /**
     * Whether the line break between two tokens can be dropped.
     */
    private static function isNewlineRedundant($last, $type, $token, $nextType, $js, $offset)
    {
        if ($type === 'punctuator' && in_array($last, ['{', '(', '[', ',', ';', ':', '?', '=', '=>', '&', '|', '<', '>', '*', '%', '^', '~', '!'], true)) {
            return true;
        }
        if ($type === 'string' && substr($last, -2) === '${') {
            return true;
        }
        if ($nextType !== 'punctuator') {
            // "}" that continues a template string
            return $nextType === 'string' && $token[0] === '}';
        }
        if ($token === '.') {
            // ".5" and "..." start a new expression, ".name" continues the previous one
            return $type !== 'word' && preg_match('~\G\.[\s\w$#]~', $js, $match, 0, $offset) && !preg_match('~\G\.\d~', $js, $match, 0, $offset);
        }

        return in_array($token, ['}', ')', ']', ',', ';', ':'], true);
    }

    /**
     * Whether two tokens would turn into something else without a space.
     */
    private static function isSpaceRequired($last, $type, $token, $nextType)
    {
        $isWord = $nextType === 'word';
        if ($type === 'word') {
            return $isWord || ($token === '.' && ctype_digit($last[0]));
        }
        if ($type === 'regex') {
            return $isWord;
        }

        $pair = substr($last, -1) . $token[0];

        return $type === 'punctuator' && $nextType !== 'string' && in_array($pair, ['++', '--', '//', '<!', '->'], true);
    }

}
