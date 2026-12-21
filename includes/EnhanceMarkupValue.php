<?php

/** Validation shared by tag handlers and the expression evaluator. */
final class EnhanceMarkupValue {
    public static function text($value): string {
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function number($value): float {
        if (!is_numeric($value) || !is_finite((float)$value)) {
            throw new InvalidArgumentException('A finite number is required.');
        }
        return (float)$value;
    }

    public static function log2(float $value): float {
        if ($value <= 0) {
            throw new InvalidArgumentException('The base-2 logarithm requires a positive number.');
        }
        return log($value, 2);
    }

    public static function integer($value, int $min, int $max): int {
        $raw = trim((string)$value);
        if (!preg_match('/^[+-]?\d+$/D', $raw)) {
            throw new InvalidArgumentException("An integer between $min and $max is required.");
        }
        $number = filter_var($raw, FILTER_VALIDATE_INT);
        // FILTER_VALIDATE_INT rejects leading zeroes; decimal notation is intentional here.
        if ($number === false) {
            $negative = str_starts_with($raw, '-');
            $digits = ltrim(ltrim($raw, '+-'), '0');
            $normalized = ($negative ? '-' : '') . ($digits === '' ? '0' : $digits);
            $number = filter_var($normalized, FILTER_VALIDATE_INT);
        }
        if ($number === false || $number < $min || $number > $max) {
            throw new InvalidArgumentException("An integer between $min and $max is required.");
        }
        return $number;
    }

    public static function listItems(string $input): array {
        if (trim($input) === '') {
            throw new InvalidArgumentException('At least one value is required.');
        }
        $values = explode(',', $input, 4097);
        if (count($values) > 4096) {
            throw new InvalidArgumentException('At most 4096 values are allowed.');
        }
        return $values;
    }

    public static function numbers(string $input): array {
        return array_map([self::class, 'number'], self::listItems($input));
    }

    public static function average(array $values): float {
        if (!$values) {
            throw new InvalidArgumentException('At least one number is required.');
        }
        $sum = self::compensatedSum($values, 1);
        if (is_finite($sum)) {
            return $sum / count($values);
        }

        // A power of two keeps the binary digits intact. The list holds at most 4096 values.
        return (self::compensatedSum($values, 4096) / count($values)) * 4096;
    }

    private static function compensatedSum(array $values, int $scale): float {
        $sum = 0.0;
        $correction = 0.0;
        foreach ($values as $value) {
            $value /= $scale;
            $next = $sum + $value;
            // Recover the low digits lost when adding numbers of very different sizes.
            $correction += abs($sum) >= abs($value)
                ? ($sum - $next) + $value
                : ($value - $next) + $sum;
            $sum = $next;
        }
        return $sum + $correction;
    }

    public static function median(array $values): float {
        if (!$values) {
            throw new InvalidArgumentException('At least one number is required.');
        }
        sort($values, SORT_NUMERIC);
        $middle = intdiv(count($values), 2);
        return count($values) % 2 ? $values[$middle] : $values[$middle - 1] / 2 + $values[$middle] / 2;
    }

    /** Accept one CSS color, never arbitrary CSS declarations, URLs or variables. */
    public static function color(string $value): string {
        $value = strtolower(trim($value));
        if (preg_match('/^#(?:[a-f0-9]{3}|[a-f0-9]{4}|[a-f0-9]{6}|[a-f0-9]{8})$/D', $value)
            || preg_match('/^[a-z]{1,32}$/D', $value)
        ) {
            return $value;
        }
        if (preg_match('/^(rgb|rgba|hsl|hsla)\(([^()]*)\)$/D', $value, $match)) {
            $parts = array_map('trim', explode(',', $match[2]));
            $alpha = str_ends_with($match[1], 'a');
            if (count($parts) !== ($alpha ? 4 : 3)) {
                throw new InvalidArgumentException('Invalid color components.');
            }
            foreach ($parts as $index => $part) {
                if (!preg_match('/^(?:\d+(?:\.\d+)?|\.\d+)(%)?$/D', $part, $component)) {
                    throw new InvalidArgumentException('Invalid color component.');
                }
                $percent = isset($component[1]) && $component[1] === '%';
                $number = (float)$part;
                $hsl = str_starts_with($match[1], 'hsl');
                $limit = $percent ? 100 : ($index === 3 ? 1 : ($hsl ? 360 : 255));
                if (($hsl && ($index === 1 || $index === 2) && !$percent) || $number > $limit) {
                    throw new InvalidArgumentException('Color component out of range.');
                }
            }
            return $match[1] . '(' . implode(',', $parts) . ')';
        }
        throw new InvalidArgumentException('Use a named, HEX, RGB(A), or HSL(A) color.');
    }

    public static function length(string $value): string {
        $value = strtolower(trim($value));
        if (!preg_match('/^(\d+(?:\.\d+)?|\.\d+)(px|em|rem|%|vw|vh)?$/D', $value, $match)) {
            throw new InvalidArgumentException('Use a non-negative CSS length (px, em, rem, %, vw, vh).');
        }
        $unit = $match[2] ?? '';
        if (($unit === '' && (float)$match[1] !== 0.0) || (float)$match[1] > 10000) {
            throw new InvalidArgumentException('CSS length out of range.');
        }
        return $value;
    }
}
