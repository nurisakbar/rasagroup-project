<?php

namespace Tests\Unit;

use App\Services\FaspayConfig;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class FaspayMerchantDisplayNameTest extends TestCase
{
    #[Test]
    public function nama_merchant_qris_per_perusahaan(): void
    {
        $this->assertSame('Rasa Group', FaspayConfig::merchantDisplayName('rdi'));
        $this->assertSame('Rasa Group - MCR', FaspayConfig::merchantDisplayName('mcr'));
        $this->assertSame('Rasa Group', FaspayConfig::merchantDisplayName(null));
    }
}
