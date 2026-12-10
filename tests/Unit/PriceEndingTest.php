<?php

namespace Dashed\DashedEcommerceCore\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Dashed\DashedEcommerceCore\Classes\PriceEnding;

class PriceEndingTest extends TestCase
{
    /** @dataProvider cases */
    public function test_rounds_up_to_ending(float $price, float $ceiling, float $expected): void
    {
        $this->assertEqualsWithDelta($expected, PriceEnding::roundUp($price, 0.95, $ceiling), 0.0001);
    }

    public static function cases(): array
    {
        return [
            '59.99 x 0.75' => [44.9925, 59.99, 45.95],
            '79.99 x 0.75' => [59.9925, 79.99, 60.95],
            '14.99 x 0.75' => [11.2425, 14.99, 11.95],
            '12.50 x 0.75' => [9.375, 12.50, 9.95],
            '179.99 x 0.75' => [134.9925, 179.99, 135.95],
            'already x.95' => [44.95, 59.99, 44.95],
            'just under' => [44.9499, 59.99, 44.95],
            'ceiling reached keeps price' => [9.5, 9.9, 9.5],
        ];
    }

    public function test_invalid_ending_leaves_price(): void
    {
        $this->assertSame(10.0, PriceEnding::roundUp(10.0, 0.0, 20.0));
        $this->assertSame(10.0, PriceEnding::roundUp(10.0, 1.0, 20.0));
    }
}
