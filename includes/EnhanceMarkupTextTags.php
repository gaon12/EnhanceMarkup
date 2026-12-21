<?php

/** Convert text, bytes and Unicode code points. */
trait EnhanceMarkupTextTags {
    public static function urlencodeRender($input, $args, $parser, $frame) {
        return urlencode($input);
    }

    public static function urldecodeRender($input, $args, $parser, $frame) {
        return urldecode($input);
    }

    public static function lenRender($input, $args, $parser, $frame) {
        return mb_strlen($input, 'UTF-8');
    }

    public static function upperRender($input, $args, $parser, $frame) {
        return mb_strtoupper($input, 'UTF-8');
    }

    public static function lowerRender($input, $args, $parser, $frame) {
        return mb_strtolower($input, 'UTF-8');
    }

    public static function rmspacesRender($input, $args, $parser, $frame) {
        return preg_replace('/\s+/u', '', $input);
    }

    public static function reverseRender($input, $args, $parser, $frame) {
        return implode('', array_reverse(mb_str_split($input, 1, 'UTF-8')));
    }

    public static function sortAscRender($input, $args, $parser, $frame) {
        $chars = mb_str_split($input, 1, 'UTF-8');
        sort($chars, SORT_STRING);
        return implode('', $chars);
    }

    public static function sortDescRender($input, $args, $parser, $frame) {
        $chars = mb_str_split($input, 1, 'UTF-8');
        rsort($chars, SORT_STRING);
        return implode('', $chars);
    }

    public static function isupperRender($input, $args, $parser, $frame) {
        return mb_strtoupper($input, 'UTF-8') === $input && mb_strtolower($input, 'UTF-8') !== $input ? 'True' : 'False';
    }

    public static function islowerRender($input, $args, $parser, $frame) {
        return mb_strtolower($input, 'UTF-8') === $input && mb_strtoupper($input, 'UTF-8') !== $input ? 'True' : 'False';
    }

    public static function countRender($input, $args, $parser, $frame) {
        if (!isset($args['value'])) {
            throw new InvalidArgumentException('The value argument is required.');
        }
        return $args['value'] === '' ? 0 : mb_substr_count($input, $args['value'], 'UTF-8');
    }

    public static function hashRender($input, $args, $parser, $frame) {
        $type = strtolower($args['type'] ?? 'md5');
        if (!in_array($type, hash_algos(), true)) {
            throw new InvalidArgumentException('Unsupported hash algorithm.');
        }
        return hash($type, $input);
    }

    public static function asciiRender($input, $args, $parser, $frame) {
        $type = strtolower($args['type'] ?? '');
        $to = strtolower($args['to'] ?? '');
        if (!in_array($type, ['str', '10', '16'], true) || !in_array($to, ['str', '10', '16'], true)) {
            throw new InvalidArgumentException('Use str, 10, or 16 for type and to.');
        }
        $results = [];
        foreach (preg_split('/[\s,]+/u', trim($input), -1, PREG_SPLIT_NO_EMPTY) as $value) {
            if ($type === 'str') {
                if (strlen($value) !== 1 || ord($value) > 127) {
                    throw new InvalidArgumentException('ASCII input must be a single ASCII character.');
                }
                $number = ord($value);
            } elseif ($type === '16') {
                if (!preg_match('/^(?:0x)?[0-9a-f]{1,2}$/iD', $value)) { throw new InvalidArgumentException('Invalid hexadecimal byte.'); }
                $number = hexdec($value);
            } else { $number = EnhanceMarkupValue::integer($value, 0, 255); }
            $results[] = match ($to) { 'str' => mb_chr($number, 'UTF-8'), '10' => (string)$number, '16' => strtoupper(dechex($number)) };
        }
        return implode(', ', $results);
    }

    public static function unicodeRender($input, $args, $parser, $frame) {
        $type = strtolower($args['type'] ?? '');
        $to = strtolower($args['to'] ?? '');
        if (!(($type === 'str' && $to === '16') || ($type === '16' && $to === 'str'))) {
            throw new InvalidArgumentException('Use str to 16 or 16 to str.');
        }
        $results = [];
        foreach (preg_split('/[\s,]+/u', trim($input), -1, PREG_SPLIT_NO_EMPTY) as $value) {
            if ($type === 'str') {
                if (mb_strlen($value, 'UTF-8') !== 1) {
                    throw new InvalidArgumentException('Each value must be one Unicode code point.');
                }
                $results[] = 'U+' . strtoupper(dechex(mb_ord($value, 'UTF-8')));
            } else {
                if (!preg_match('/^(?:U\+)?([0-9a-f]{1,6})$/iD', $value, $m)) { throw new InvalidArgumentException('Invalid Unicode code point.'); }
                $codepoint = hexdec($m[1]);
                if ($codepoint > 0x10ffff || ($codepoint >= 0xd800 && $codepoint <= 0xdfff)) {
                    throw new InvalidArgumentException('Invalid Unicode scalar value.');
                }
                $results[] = mb_chr($codepoint, 'UTF-8');
            }
        }
        $result = implode($to === 'str' ? '' : ', ', $results);
        // Keep NFC normalization when intl is installed; conversion itself only requires mbstring.
        return $to === 'str' && class_exists(Normalizer::class) ? Normalizer::normalize($result, Normalizer::FORM_C) : $result;
    }
}
