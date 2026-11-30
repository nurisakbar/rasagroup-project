<?php

namespace Tests\Unit;

use App\Services\FaspaySnapService;
use PHPUnit\Framework\TestCase;

class FaspaySnapPhoneSanitizationTest extends TestCase
{
    public function test_sanitizes_phone_number_for_faspay_snap(): void
    {
        $this->assertSame('0895333779855', FaspaySnapService::sanitizePhoneNo('+62 895 3337 79855'));
        $this->assertSame('081234567890', FaspaySnapService::sanitizePhoneNo('62812-3456-7890'));
        $this->assertSame('081234567890', FaspaySnapService::sanitizePhoneNo('0812 3456 7890'));
        $this->assertSame('081234567890', FaspaySnapService::sanitizePhoneNo(null));
        $this->assertSame('081234567890', FaspaySnapService::sanitizePhoneNo(''));
        $this->assertSame('081234567890', FaspaySnapService::sanitizePhoneNo('abc'));
        $this->assertSame('081234567890123', FaspaySnapService::sanitizePhoneNo('+62 812 3456 7890 123456'));
    }
}
