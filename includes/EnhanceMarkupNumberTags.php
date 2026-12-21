<?php

/** Handle constants, logarithms, statistics and rounding. */
trait EnhanceMarkupNumberTags {
    private static function constant(float $value, string $input): float {
        return round($value, trim($input) === '' ? 14 : EnhanceMarkupValue::integer($input, 0, 14));
    }

    public static function piRender($input, $args, $parser, $frame) {
        return self::constant(M_PI, $input);
    }

    public static function log2Render($input, $args, $parser, $frame): float {
        $result = EnhanceMarkupValue::log2(EnhanceMarkupValue::number($input));
        return isset($args['digits'])
            ? round($result, EnhanceMarkupValue::integer($args['digits'], 0, 14))
            : $result;
    }

    public static function eulerRender($input, $args, $parser, $frame) {
        return self::constant(M_E, $input);
    }

    public static function sqrt2Render($input, $args, $parser, $frame) {
        return self::constant(M_SQRT2, $input);
    }

    public static function mathcalcRender($input, $args, $parser, $frame) {
        return (new EnhanceMarkupMath())->execute(html_entity_decode($input, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    public static function averageRender($input, $args, $parser, $frame) {
        return EnhanceMarkupValue::average(EnhanceMarkupValue::numbers($input));
    }

    public static function medianRender($input, $args, $parser, $frame) {
        return EnhanceMarkupValue::median(EnhanceMarkupValue::numbers($input));
    }

    public static function modeRender($input, $args, $parser, $frame) {
        $values = array_map('trim', EnhanceMarkupValue::listItems($input));
        $counts = array_count_values($values);
        return implode(', ', array_keys($counts, max($counts), true));
    }

    private static function rounded(string $input, array $args, string $operation): float {
        $value = EnhanceMarkupValue::number($input);
        $digits = EnhanceMarkupValue::integer($args['digits'] ?? 0, -14, 14);
        // Scaling 0.29 by 100 can produce 28.999999999999996.
        // Keep numbers already at the requested precision unchanged.
        $nearest = round($value, $digits);
        if ($operation === 'round' || $nearest === $value) {
            return $nearest;
        }
        $scale = 10 ** $digits;
        $scaled = $value * $scale;
        if (!is_finite($scaled)) {
            throw new InvalidArgumentException('Number is too large at this precision.');
        }
        return ($operation === 'ceil' ? ceil($scaled) : floor($scaled)) / $scale;
    }

    public static function ceilRender($input, $args, $parser, $frame) {
        return self::rounded($input, $args, 'ceil');
    }

    public static function roundRender($input, $args, $parser, $frame) {
        return self::rounded($input, $args, 'round');
    }

    public static function floorRender($input, $args, $parser, $frame) {
        return self::rounded($input, $args, 'floor');
    }
}
