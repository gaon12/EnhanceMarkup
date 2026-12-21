<?php

/** Bounded expression parser. Input is data; no PHP code or dynamic functions are evaluated. */
final class EnhanceMarkupMath {
    private const PRECEDENCE = [
        '||' => 10, '&&' => 20, '==' => 30, '!=' => 30,
        '<' => 40, '<=' => 40, '>' => 40, '>=' => 40,
        '+' => 50, '-' => 50, '*' => 60, '/' => 60, '%' => 60, '^' => 80, '**' => 80,
    ];
    private const ALIASES = [
        'arcsin' => 'asin', 'arccos' => 'acos', 'arctan' => 'atan', 'arctg' => 'atan', 'atn' => 'atan',
        'tg' => 'tan', 'tn' => 'tan', 'cosec' => 'csc', 'arccosec' => 'arccsc',
        'ctg' => 'cot', 'cotan' => 'cot', 'cotg' => 'cot', 'ctn' => 'cot',
        'arcctg' => 'arccot', 'arccotan' => 'arccot', 'ln' => 'log', 'lg' => 'log10',
    ];
    /** Only these PHP math functions can be called. Bounds are checked before dispatch. */
    private const FUNCTIONS = [
        'abs' => [1, 1], 'acos' => [1, 1], 'acosh' => [1, 1], 'asin' => [1, 1],
        'asinh' => [1, 1], 'atan' => [1, 1], 'atan2' => [2, 2], 'atanh' => [1, 1],
        'ceil' => [1, 1], 'cos' => [1, 1], 'cosh' => [1, 1], 'deg2rad' => [1, 1],
        'exp' => [1, 1], 'expm1' => [1, 1], 'floor' => [1, 1], 'fmod' => [2, 2],
        'hypot' => [2, 2], 'log' => [1, 2], 'log10' => [1, 1], 'log1p' => [1, 1],
        'pow' => [2, 2], 'rad2deg' => [1, 1], 'sin' => [1, 1], 'sinh' => [1, 1],
        'sqrt' => [1, 1], 'tan' => [1, 1], 'tanh' => [1, 1],
    ];
    private array $tokens = [];
    private int $position = 0;

    public function execute(string $expression, int $nestedDepth = 0) {
        if ($nestedDepth > 16 || strlen($expression) > 4096 || trim($expression) === '') {
            throw new InvalidArgumentException('Expression is empty or exceeds the expression limits.');
        }
        $this->tokens = $this->tokenize($expression);
        $this->position = 0;
        $tree = $this->parse(0, 0);
        if ($this->position !== count($this->tokens)) {
            throw new InvalidArgumentException('Unexpected expression token.');
        }
        $result = $this->evaluate($tree, 0, $nestedDepth);
        if (is_array($result)) {
            throw new InvalidArgumentException('The expression must return a number or text, not an array.');
        }
        return $this->finite($result);
    }

    private function tokenize(string $expression): array {
        $pattern = <<<'REGEX'
~\G\s*(?:(\d+(?:\.\d*)?(?:[eE][+-]?\d+)?|\.\d+(?:[eE][+-]?\d+)?)|([a-zA-Z_][a-zA-Z_0-9]*)|("(?:[^"\\]|\\.)*"|'(?:[^'\\]|\\.)*')|(\*\*|&&|\|\||==|!=|<=|>=|[+*/%^!<>()=,\-]))~s
REGEX;
        $tokens = [];
        $offset = 0;
        $expression = rtrim($expression);
        while ($offset < strlen($expression)) {
            if (count($tokens) >= 1024 || !preg_match($pattern, $expression, $match, 0, $offset)) {
                throw new InvalidArgumentException('Invalid expression or too many tokens.');
            }
            $offset += strlen($match[0]);
            if (($match[1] ?? '') !== '') {
                $tokens[] = ['number', EnhanceMarkupValue::number($match[1])];
            } elseif (($match[2] ?? '') !== '') {
                $tokens[] = ['name', strtolower($match[2])];
            } elseif (($match[3] ?? '') !== '') {
                $quote = $match[3][0];
                $tokens[] = ['string', str_replace(['\\' . $quote, '\\\\'], [$quote, '\\'], substr($match[3], 1, -1))];
            } else {
                $tokens[] = ['operator', $match[4]];
            }
        }
        return $tokens;
    }

    private function peek(): ?string {
        return ($this->tokens[$this->position][0] ?? null) === 'operator'
            ? (string)$this->tokens[$this->position][1] : null;
    }

    private function expect(string $token): void {
        if ($this->peek() !== $token) {
            throw new InvalidArgumentException('Missing expression delimiter.');
        }
        $this->position++;
    }

    /** Precedence climbing; exponentiation binds tighter than unary minus and is right-associative. */
    private function parse(int $minimum, int $depth): array {
        if ($depth > 64 || !isset($this->tokens[$this->position])) {
            throw new InvalidArgumentException('Expression is incomplete or nested too deeply.');
        }
        [$type, $value] = $this->tokens[$this->position++];
        if ($type === 'number' || $type === 'string') {
            $left = ['literal', $value];
        } elseif ($value === '(') {
            $left = $this->parse(0, $depth + 1);
            $this->expect(')');
        } elseif (in_array($value, ['+', '-', '!'], true)) {
            $left = ['unary', $value, $this->parse($value === '!' ? 65 : 70, $depth + 1)];
        } elseif ($type === 'name') {
            if ($this->peek() === '(') {
                $this->position++;
                $arguments = [];
                if ($this->peek() !== ')') {
                    do {
                        if (count($arguments) >= 256) {
                            throw new InvalidArgumentException('Too many function arguments.');
                        }
                        $arguments[] = $this->parse(0, $depth + 1);
                        if ($this->peek() !== ',') {
                            break;
                        }
                        $this->position++;
                    } while (true);
                }
                $this->expect(')');
                $left = ['call', $value, $arguments];
            } else {
                $constants = ['pi' => M_PI, 'e' => M_E, 'true' => 1, 'false' => 0];
                if (!array_key_exists($value, $constants)) {
                    throw new InvalidArgumentException('Unknown expression constant.');
                }
                $left = ['literal', $constants[$value]];
            }
        } else {
            throw new InvalidArgumentException('Unexpected expression token.');
        }
        while (($operator = $this->peek()) !== null && isset(self::PRECEDENCE[$operator])
            && self::PRECEDENCE[$operator] >= $minimum
        ) {
            $this->position++;
            $priority = self::PRECEDENCE[$operator];
            $right = $this->parse($priority + (in_array($operator, ['^', '**'], true) ? 0 : 1), $depth + 1);
            $left = ['binary', $operator, $left, $right];
        }
        return $left;
    }

    private function evaluate(array $node, int $depth, int $nestedDepth) {
        if ($depth > 64) {
            throw new InvalidArgumentException('Expression is nested too deeply.');
        }
        if ($node[0] === 'literal') {
            return $node[1];
        }
        $evaluate = fn(array $child) => $this->evaluate($child, $depth + 1, $nestedDepth);
        if ($node[0] === 'unary') {
            $value = $this->numeric($evaluate($node[2]));
            return match ($node[1]) { '+' => $value, '-' => -$value, '!' => (int)!$value };
        }
        if ($node[0] === 'binary') {
            $left = $evaluate($node[2]);
            $operator = $node[1];
            // Unselected branches never run, including divisions and expensive nested functions.
            if ($operator === '&&' && !$this->numeric($left)) {
                return 0;
            }
            if ($operator === '||' && $this->numeric($left)) {
                return 1;
            }
            $right = $evaluate($node[3]);
            if ($operator === '==' || $operator === '!=') {
                $equal = is_string($left) || is_string($right)
                    ? (string)$left === (string)$right : $left == $right;
                return (int)($operator === '==' ? $equal : !$equal);
            }
            $a = $this->numeric($left);
            $b = $this->numeric($right);
            $result = match ($operator) {
                '+' => $a + $b, '-' => $a - $b, '*' => $a * $b,
                '/' => $b == 0 ? throw new InvalidArgumentException('Division by zero.') : $a / $b,
                '%' => $b == 0 ? throw new InvalidArgumentException('Division by zero.') : fmod($a, $b),
                '^', '**' => $a ** $b,
                '<' => (int)($a < $b), '<=' => (int)($a <= $b),
                '>' => (int)($a > $b), '>=' => (int)($a >= $b),
                '&&' => (int)($a && $b), '||' => (int)($a || $b),
            };
            return $this->finite($result);
        }
        $name = self::ALIASES[$node[1]] ?? $node[1];
        $nodes = $node[2];
        if ($name === 'if') {
            $this->arity($nodes, 3, 3);
            $condition = $evaluate($nodes[0]);
            if (is_string($condition)) {
                $condition = (new self())->execute($condition, $nestedDepth + 1);
            }
            $result = $evaluate($nodes[$this->numeric($condition) != 0 ? 1 : 2]);
            return is_string($result) ? (new self())->execute($result, $nestedDepth + 1) : $result;
        }
        $args = array_map($evaluate, $nodes);
        if ($name === 'array') {
            return array_map([$this, 'numeric'], $args);
        }
        if (in_array($name, ['min', 'max', 'avg', 'median'], true)) {
            $values = count($args) === 1 && is_array($args[0]) ? $args[0] : $args;
            $this->arity($values, 1, 256);
            $values = array_map([$this, 'numeric'], $values);
            return $this->finite(match ($name) {
                'min' => min($values), 'max' => max($values),
                'avg' => EnhanceMarkupValue::average($values),
                'median' => EnhanceMarkupValue::median($values),
            });
        }
        if ($name === 'pi') {
            $this->arity($args, 0, 0);
            return M_PI;
        }
        if (in_array($name, ['bindec', 'hexdec', 'octdec'], true)) {
            $this->arity($args, 1, 1);
            $raw = (string)$args[0];
            $pattern = match ($name) { 'bindec' => '/^[01]+$/D', 'hexdec' => '/^[0-9a-f]+$/iD', 'octdec' => '/^[0-7]+$/D' };
            if (strlen($raw) > 64 || !preg_match($pattern, $raw)) {
                throw new InvalidArgumentException('Invalid base conversion input.');
            }
            return $name($raw);
        }
        $special = ['log2' => [1, 1], 'round' => [1, 2], 'intdiv' => [2, 2], 'decbin' => [1, 1], 'dechex' => [1, 1],
            'decoct' => [1, 1], 'sec' => [1, 1], 'csc' => [1, 1], 'cot' => [1, 1],
            'arcsec' => [1, 1], 'arccsc' => [1, 1], 'arccot' => [1, 1]];
        $bounds = self::FUNCTIONS[$name] ?? $special[$name] ?? null;
        if ($bounds === null) {
            throw new InvalidArgumentException('Unknown expression function.');
        }
        $this->arity($args, $bounds[0], $bounds[1]);
        $args = array_map([$this, 'numeric'], $args);
        $x = $args[0];
        if (isset(self::FUNCTIONS[$name])) {
            return $this->finite($name(...$args));
        }
        return $this->finite(match ($name) {
            'log2' => EnhanceMarkupValue::log2($x),
            'round' => round($x, EnhanceMarkupValue::integer($args[1] ?? 0, -14, 14)),
            'intdiv' => intdiv(EnhanceMarkupValue::integer($x, PHP_INT_MIN, PHP_INT_MAX),
                EnhanceMarkupValue::integer($args[1], PHP_INT_MIN, PHP_INT_MAX)),
            'decbin', 'dechex', 'decoct' => $name(EnhanceMarkupValue::integer($x, PHP_INT_MIN, PHP_INT_MAX)),
            'sec' => 1 / cos($x), 'csc' => 1 / sin($x), 'cot' => cos($x) / sin($x),
            'arcsec' => acos(1 / $x), 'arccsc' => asin(1 / $x), 'arccot' => M_PI / 2 - atan($x),
        });
    }

    private function numeric($value): float {
        return EnhanceMarkupValue::number(is_bool($value) ? (int)$value : $value);
    }

    private function finite($value) {
        if ((is_float($value) || is_int($value)) && !is_finite((float)$value)) {
            throw new InvalidArgumentException('Expression result is outside the finite number range.');
        }
        return $value;
    }

    private function arity(array $args, int $min, int $max): void {
        if (count($args) < $min || count($args) > $max) {
            throw new InvalidArgumentException('Incorrect number of function arguments.');
        }
    }
}
