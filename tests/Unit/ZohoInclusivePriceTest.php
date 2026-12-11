<?php

namespace Tests\Unit;

use App\Services\ZohoService;
use PHPUnit\Framework\TestCase;

class ZohoInclusivePriceTest extends TestCase
{
    public function test_ppn_order_price_includes_eleven_percent(): void
    {
        $this->assertSame(111000.0, ZohoService::inclusivePrice(100000, ZohoService::PPN_MULTIPLIER));
        $this->assertSame(242000.0, ZohoService::inclusivePrice('218018.02', ZohoService::PPN_MULTIPLIER));
    }

    public function test_non_ppn_order_price_is_unchanged(): void
    {
        $this->assertSame(100000.0, ZohoService::inclusivePrice(100000, 1.0));
    }

    public function test_price_is_rounded_to_two_decimals(): void
    {
        $this->assertSame(87468.0, ZohoService::inclusivePrice(78800, 1.11));
        $this->assertSame(1.11, ZohoService::inclusivePrice(1, 1.11));
        $this->assertSame(3.33, ZohoService::inclusivePrice(3.0033, 1.11));
    }
}
