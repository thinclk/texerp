<?php

namespace Tests\Unit;

use App\Modules\Payroll\Support\Formula;
use App\Modules\Payroll\Support\Money;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class PayrollMathTest extends TestCase
{
    public function test_rounding_is_exact_and_half_away_from_zero(): void
    {
        $this->assertSame('0.30', Money::round(Money::add('0.1', '0.2')));
        $this->assertSame(['1.01', '-1.01', '1.00'], [Money::round('1.005'), Money::round('-1.005'), Money::round('1.0049')]);
        $this->assertSame('1935.48', Money::round(Money::div('60000', '31')));
        $this->assertSame(['101.00', '100.00'], [Money::roundTo('100.50', '1'), Money::roundTo('104.99', '10')]);
    }

    public function test_formulas_follow_precedence_and_functions(): void
    {
        $value = fn (string $f) => Money::round(Formula::evaluate($f, ['BASIC' => '1000', 'DAYS' => '3']));

        $this->assertSame('1006.00', $value('basic + DAYS * 2'));
        $this->assertSame('500.00', $value('min(BASIC, 500)'));
        $this->assertSame('333.33', $value('(BASIC / DAYS)'));
        $this->assertSame('0.00', $value('max(-BASIC, 0)'));
    }

    public function test_formulas_cannot_reach_anything_but_arithmetic(): void
    {
        foreach (['system("x")', 'BASIC; DROP TABLE users', '$x + 1', 'phpinfo()', '`ls`', 'BASIC ** 2', '1 /0', 'UNKNOWN + 1', '(1', str_repeat('(', 40).'1'.str_repeat(')', 40)] as $formula) {
            try {
                Formula::evaluate($formula, ['BASIC' => '10']);
                $this->fail("Accepted: {$formula}");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
