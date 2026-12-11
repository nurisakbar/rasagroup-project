<?php

namespace Tests\Unit;

use App\Models\Order;
use App\Models\Warehouse;
use Tests\TestCase;

class OrderShouldSyncToZohoTest extends TestCase
{
    private function orderFrom(?string $stockSource): Order
    {
        $order = new Order();
        $warehouse = new Warehouse();
        $warehouse->stock_source = $stockSource;
        $order->setRelation('sourceWarehouse', $warehouse);

        return $order;
    }

    public function test_zoho_stock_warehouse_syncs_to_zoho(): void
    {
        $this->assertTrue($this->orderFrom('zoho')->shouldSyncToZoho());
    }

    public function test_qad_stock_warehouse_does_not_sync_to_zoho(): void
    {
        $this->assertFalse($this->orderFrom('qad')->shouldSyncToZoho());
        $this->assertFalse($this->orderFrom(null)->shouldSyncToZoho());
    }
}
