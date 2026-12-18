<?php

declare(strict_types=1);

namespace Bizway\Messages\Test\Unit\Model;

use Bizway\Messages\Model\PhoneNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PhoneNumberTest extends TestCase
{
    public static function phones(): array
    {
        return [
            'Brazilian mobile' => ['(11) 98765-4321', 'BR', '5511987654321'],
            'Brazilian landline' => ['(11) 3322-1100', 'BR', '551133221100'],
            'Brazilian with zero' => ['011 98765-4321', 'BR', '5511987654321'],
            'Brazilian with 55' => ['55 11 98765-4321', 'BR', '5511987654321'],
            'area code 55 is not the country' => ['(55) 98765-4321', 'BR', '5555987654321'],
            'Brazilian without area code' => ['98765-4321', 'BR', null],
            'plus wins over the country' => ['+1 (212) 555-0123', 'BR', '12125550123'],
            'Brazilian with plus' => ['+55 11 98765-4321', 'US', '5511987654321'],
            'double zero' => ['0049 1512 3456789', 'DE', '4915123456789'],
            'American' => ['(212) 555-0123', 'US', '12125550123'],
            'American with 1' => ['1 212 555 0123', 'US', '12125550123'],
            'German with zero' => ['01512 3456789', 'DE', '4915123456789'],
            'German with code' => ['49 1512 3456789', 'DE', '4915123456789'],
            'Italian starting like the code' => ['391 234 5678', 'IT', '393912345678'],
            'Italian landline keeps its zero' => ['06 1234 5678', 'IT', '390612345678'],
            'Portuguese' => ['912 345 678', 'PT', '351912345678'],
            'Russian with 8' => ['8 912 345-67-89', 'RU', '79123456789'],
            'empty' => ['', 'BR', null],
            'words' => ['does not have one', 'US', null],
            'unknown country' => ['912345678', 'XX', null],
            'too long' => ['+1234567890123456', 'US', null],
        ];
    }

    /**
     * @dataProvider phones
     */
    #[DataProvider('phones')]
    public function testNormalize(string $typed, string $country, ?string $expected): void
    {
        $this->assertSame($expected, (new PhoneNumber())->normalize($typed, $country));
    }

    public function testMaskHidesTheMiddle(): void
    {
        $this->assertSame('+5511*****4321', (new PhoneNumber())->mask('5511987654321'));
    }
}
