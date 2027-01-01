<?php

namespace App\Modules\Payroll\Support;

use InvalidArgumentException;

/**
 * A small arithmetic language for salary components: numbers, named values, + - * /, brackets, min(a, b) and
 * max(a, b). It is parsed here; nothing is ever evaluated as PHP, SQL or any other code.
 */
final class Formula
{
    /** @var list<string> */
    private array $tokens = [];

    private int $at = 0;

    private int $depth = 0;

    /** @param  array<string, string>  $values */
    private function __construct(private readonly array $values) {}

    /** @param  array<string, string>  $values  NAME => decimal */
    public static function evaluate(string $formula, array $values): string
    {
        $parser = new self($values);
        $formula = strtoupper(trim($formula));
        if ($formula === '' || strlen($formula) > 500) {
            throw new InvalidArgumentException('Enter a formula of at most 500 characters.');
        }
        preg_match_all('/\s*(\d+(?:\.\d+)?|[A-Z][A-Z0-9_]*|[-+*\/(),]|\S)/', $formula, $m);
        $parser->tokens = $m[1];
        $result = $parser->expression();
        if ($parser->at < count($parser->tokens)) {
            throw new InvalidArgumentException("Unexpected '{$parser->tokens[$parser->at]}'.");
        }

        return $result;
    }

    /** Throws when the formula is malformed or names something unknown. @param  list<string>  $names */
    public static function validate(string $formula, array $names): void
    {
        self::evaluate($formula, array_fill_keys($names, '1.5'));
    }

    private function peek(): ?string
    {
        return $this->tokens[$this->at] ?? null;
    }

    private function take(?string $expected = null): string
    {
        $token = $this->tokens[$this->at++] ?? throw new InvalidArgumentException('The formula ends too early.');
        if ($expected !== null && $token !== $expected) {
            throw new InvalidArgumentException("Expected '{$expected}', found '{$token}'.");
        }

        return $token;
    }

    private function expression(): string
    {
        $value = $this->term();
        while (in_array($this->peek(), ['+', '-'], true)) {
            $value = $this->take() === '+' ? Money::add($value, $this->term()) : Money::sub($value, $this->term());
        }

        return $value;
    }

    private function term(): string
    {
        $value = $this->factor();
        while (in_array($this->peek(), ['*', '/'], true)) {
            $value = $this->take() === '*' ? Money::mul($value, $this->factor()) : Money::div($value, $this->factor());
        }

        return $value;
    }

    private function factor(): string
    {
        if (++$this->depth > 30) {
            throw new InvalidArgumentException('The formula is nested too deeply.');
        }
        $token = $this->take();
        $value = match (true) {
            $token === '-' => Money::sub('0', $this->factor()),
            $token === '(' => tap($this->expression(), fn () => $this->take(')')),
            (bool) preg_match('/^\d/', $token) => Money::of($token),
            $token === 'MIN', $token === 'MAX' => $this->pick($token),
            array_key_exists($token, $this->values) => Money::of($this->values[$token]),
            default => throw new InvalidArgumentException("Unknown name or symbol '{$token}'."),
        };
        $this->depth--;

        return $value;
    }

    private function pick(string $function): string
    {
        $this->take('(');
        $a = $this->expression();
        $this->take(',');
        $b = $this->expression();
        $this->take(')');

        return $function === 'MIN' ? Money::min($a, $b) : Money::max($a, $b);
    }
}
