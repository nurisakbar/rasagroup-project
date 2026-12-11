<?php

namespace Tests\Unit;

use App\Models\Product;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProductSellableScopeTest extends TestCase
{
    #[Test]
    public function scope_sellable_memuat_syarat_aktif_harga_dan_sumber_sinkron(): void
    {
        $query = Product::query()->sellable();
        $sql = strtolower($query->toSql());

        $this->assertStringContainsString('status', $sql);
        $this->assertStringContainsString('price', $sql);
        $this->assertStringContainsString('sync_sources', $sql);
        $this->assertSame(['active', 0, 'jubelio', 'qad'], $query->getBindings());
    }
}
