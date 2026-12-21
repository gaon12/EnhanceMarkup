<?php

/** Choose a branch, draw numbers and generate random strings without caching. */
trait EnhanceMarkupRandomTags {
    public static function randomRender($input, $args, $parser, $frame) {
        $range = EnhanceMarkupValue::integer($args['range'] ?? 2, 1, 1000000000);
        $parts = explode('|', $input, 2);
        $parser->getOutput()->updateCacheExpiry(0);
        $selected = random_int(1, $range) <= $range / 2 ? $parts[0] : ($parts[1] ?? $parts[0]);
        return $parser->recursiveTagParse($selected, $frame);
    }

    public static function drawRender($input, $args, $parser, $frame) {
        if (!preg_match('/^\s*([+-]?\d+)(?:\s*-\s*([+-]?\d+))?\s*$/D', $args['range'] ?? '0-1', $m)) {
            throw new InvalidArgumentException('Use an integer range, such as 1-10 or -10--1.');
        }
        $min = EnhanceMarkupValue::integer($m[1], -1000000000, 1000000000);
        $max = EnhanceMarkupValue::integer($m[2] ?? $m[1], -1000000000, 1000000000);
        if ($min > $max) {
            [$min, $max] = [$max, $min];
        }
        $count = EnhanceMarkupValue::integer($args['count'] ?? 1, 1, 1024);
        $duplicates = filter_var($args['duplication'] ?? false, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($duplicates === null) {
            throw new InvalidArgumentException('duplication must be true or false.');
        }
        $size = $max - $min + 1;
        if (!$duplicates && $count > $size) {
            throw new InvalidArgumentException('Cannot draw more unique numbers than the range contains.');
        }
        $parser->getOutput()->updateCacheExpiry(0);
        $results = [];
        $swaps = [];
        // Sparse partial Fisher-Yates: O(count) time and memory, regardless of range size.
        for ($i = 0; $i < $count; $i++) {
            $remaining = $size - ($duplicates ? 0 : $i);
            $index = random_int(0, $remaining - 1);
            $results[] = $min + ($duplicates ? $index : ($swaps[$index] ?? $index));
            if (!$duplicates) {
                $last = $remaining - 1;
                $swaps[$index] = $swaps[$last] ?? $last;
                unset($swaps[$last]);
            }
        }
        return implode(', ', $results);
    }

    public static function randomStringRender($input, $args, $parser, $frame) {
        $sets = ['up' => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'low' => 'abcdefghijklmnopqrstuvwxyz', 'num' => '0123456789'];
        $characters = '';
        foreach (array_unique(array_map('trim', explode(',', strtolower($args['sets'] ?? 'up,low,num')))) as $set) {
            if (!isset($sets[$set])) {
                throw new InvalidArgumentException('Use up, low, and/or num for sets.');
            }
            $characters .= $sets[$set];
        }
        $length = EnhanceMarkupValue::integer($args['len'] ?? 10, 1, 1024);
        $last = strlen($characters) - 1;
        $parser->getOutput()->updateCacheExpiry(0);
        $output = '';
        for ($i = 0; $i < $length; $i++) {
            $output .= $characters[random_int(0, $last)];
        }
        return $output;
    }
}
