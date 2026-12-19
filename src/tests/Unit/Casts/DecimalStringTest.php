<?php

declare(strict_types=1);

namespace Tests\Unit\Casts;

use App\Casts\DecimalString;
use App\Models\Position;
use App\Models\TradingAccount;
use BcMath\Number;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class DecimalStringTest extends TestCase
{
    public function test_strings_are_normalized_and_read_back(): void
    {
        $account = new TradingAccount;
        $account->balance = '00010.5000';

        $this->assertSame('10.5000', $account->balance);
    }

    public function test_integers_and_bcmath_numbers_are_accepted(): void
    {
        $account = new TradingAccount;
        $account->balance = 12;

        $this->assertSame('12', $account->balance);

        $account->balance = new Number('-1.2500');

        $this->assertSame('-1.2500', $account->balance);
    }

    public function test_null_stays_null(): void
    {
        $position = new Position;
        $position->profit = null;

        $this->assertNull($position->profit);
    }

    public function test_database_strings_pass_through_on_read(): void
    {
        $cast = new DecimalString;
        $value = $cast->get(new TradingAccount, 'balance', '10250.5000', []);

        $this->assertSame('10250.5000', $value);
    }

    public function test_floats_are_rejected(): void
    {
        $account = new TradingAccount;

        $this->expectException(InvalidArgumentException::class);

        $account->balance = 1.5;
    }

    #[DataProvider('invalidValues')]
    public function test_non_decimal_values_are_rejected(mixed $value): void
    {
        $account = new TradingAccount;

        $this->expectException(InvalidArgumentException::class);

        $account->balance = $value;
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidValues(): array
    {
        return [
            'blank' => [''],
            'spaces' => [' 1.00'],
            'plus' => ['+1.00'],
            'exponent' => ['1e2'],
            'trailing dot' => ['1.'],
            'bool' => [true],
        ];
    }
}
