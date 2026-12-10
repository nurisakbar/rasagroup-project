<?php

namespace Tests\Unit;

use App\Jobs\SendForecastToWmsJob;
use App\Services\WmsService;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SendForecastToWmsJobTest extends TestCase
{
    #[Test]
    public function payload_dibagi_per_kuartal_dengan_cycle_code(): void
    {
        $rows = [
            ['code' => 'FDE010-MB02', 'qty' => [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0, 6 => 0, 7 => 0, 8 => 0, 9 => 0, 10 => 5, 11 => 0, 12 => 120], 'touched' => []],
            ['code' => 'FG-SS-250', 'qty' => array_fill(1, 12, 0), 'touched' => [12]],
        ];

        $p = SendForecastToWmsJob::buildPayloads('CS00652', 2026, $rows);

        $this->assertCount(1, $p);
        $this->assertSame('FC-2026-Q4', $p[0]['cycle_code']);
        $this->assertSame('CS00652', $p[0]['ship_to_code']);
        $this->assertSame([
            ['item_code' => 'FDE010-MB02', 'year' => 2026, 'month' => 10, 'qty' => 5],
            ['item_code' => 'FDE010-MB02', 'year' => 2026, 'month' => 12, 'qty' => 120],
            ['item_code' => 'FG-SS-250', 'year' => 2026, 'month' => 12, 'qty' => 0],
        ], $p[0]['lines']);
    }

    #[Test]
    public function bulan_kosong_tanpa_perubahan_tidak_dikirim_dan_kuartal_terpisah(): void
    {
        $rows = [['code' => 'A', 'qty' => [1 => 3, 2 => 0, 3 => 0, 4 => 0, 5 => 0, 6 => 7, 7 => 0, 8 => 0, 9 => 0, 10 => 0, 11 => 0, 12 => 0], 'touched' => []]];

        $p = SendForecastToWmsJob::buildPayloads('CS1', 2026, $rows);

        $this->assertSame(['FC-2026-Q1', 'FC-2026-Q2'], array_column($p, 'cycle_code'));
        $this->assertSame([], SendForecastToWmsJob::buildPayloads('CS1', 2026, [['code' => 'B', 'qty' => array_fill(1, 12, 0), 'touched' => []]]));
    }

    #[Test]
    public function request_ke_wms_memakai_x_api_key_dan_endpoint_commercial(): void
    {
        config(['services.wms.api_url' => 'https://wms.test/api/v1/external', 'services.wms.api_key' => 'k']);
        Http::fake(['*' => Http::response(['ok' => true])]);

        $this->assertTrue((new WmsService())->sendCommercialForecast(['cycle_code' => 'FC-2026-Q4', 'ship_to_code' => 'CS1', 'lines' => []]));

        Http::assertSent(fn ($r) => $r->url() === 'https://wms.test/api/v1/external/forecasts/commercial'
            && $r->header('x-api-key')[0] === 'k'
            && $r['cycle_code'] === 'FC-2026-Q4');
    }

    #[Test]
    public function galat_wms_dikembalikan_sebagai_pesan(): void
    {
        config(['services.wms.api_url' => 'https://wms.test/api/v1/external', 'services.wms.api_key' => 'k']);
        Http::fake(['*' => Http::response('bad', 422)]);

        $this->assertFalse((new WmsService())->sendCommercialForecast(['cycle_code' => 'x'], $error));
        $this->assertStringContainsString('422', $error);
    }
}
