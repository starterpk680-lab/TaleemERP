<?php

namespace Tests\Unit;

use App\Core\Phone\PhoneNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PhoneNumberTest extends TestCase
{
    public static function validNumbers(): array
    {
        return [
            ['03001234567'], ['0300-1234567'], ['0300 1234567'], ['+923001234567'], ['+92 300 1234567'],
            ['923001234567'], ['00923001234567'], ['3001234567'], ['(0300) 123-4567'], [' 0300.123.4567 '],
        ];
    }

    #[DataProvider('validNumbers')]
    public function test_it_normalizes_every_common_pakistani_format(string $input): void
    {
        $this->assertSame('+923001234567', PhoneNumber::normalize($input));
    }

    public function test_it_rejects_invalid_numbers(): void
    {
        foreach (['', '0421234567', '0300123456', '030012345678', '+14155550100', 'abc', '04235761234'] as $bad) {
            $this->assertNull(PhoneNumber::normalize($bad), "Expected [$bad] to be rejected");
        }
    }

    public function test_display_and_whatsapp_formats(): void
    {
        $this->assertSame('0321-7654321', PhoneNumber::display('+923217654321'));
        $this->assertSame('923217654321', PhoneNumber::whatsapp('+923217654321'));
    }
}
