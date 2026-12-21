<?php

/** Build a syntax tree without running any function or choosing an if branch. */
final class EnhanceMarkupExpressionParser {
    private const PRECEDENCE = [
        '||' => 10, '&&' => 20, '==' => 30, '!=' => 30,
        '<' => 40, '<=' => 40, '>' => 40, '>=' => 40,
        '+' => 50, '-' => 50, '*' => 60, '/' => 60, '%' => 60, '^' => 80, '**' => 80,
    ];
    private array $tokens = [];
    private int $position = 0;

    public function parseExpression(string $expression): array {
        $this->tokens = $this->tokenize($expression);
        $this->position = 0;
        $tree = $this->parse(0, 0);
        if ($this->position !== count($this->tokens)) {
            throw new InvalidArgumentException('Unexpected expression token.');
        }
        return $tree;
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
}
