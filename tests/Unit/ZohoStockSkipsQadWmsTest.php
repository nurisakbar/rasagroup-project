<?php

namespace Tests\Unit;

use App\Models\Order;
use App\Models\Warehouse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ZohoStockSkipsQadWmsTest extends TestCase
{
    private function order(string $source, string $qadLoc = 'FG01'): Order
    {
        $w = new Warehouse(['stock_source' => $source, 'qad_location_code' => $qadLoc]);
        $o = new Order();
        $o->setRelation('sourceWarehouse', $w);

        return $o;
    }

    #[Test]
    public function sumber_zoho_tidak_dikirim_ke_qad_dan_wms(): void
    {
        $o = $this->order('zoho');
        $this->assertTrue($o->shipsFromZohoStockWarehouse());
        $this->assertFalse($o->shouldSyncToQad());
        $this->assertFalse($o->shouldSyncToWms());
    }

    #[Test]
    public function sumber_qad_tetap_dikirim(): void
    {
        $o = $this->order('qad');
        $this->assertFalse($o->shipsFromZohoStockWarehouse());
        $this->assertTrue($o->shouldSyncToQad());
        $this->assertTrue($o->shouldSyncToWms());
    }
}
