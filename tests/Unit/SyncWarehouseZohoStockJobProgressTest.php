<?php

namespace Tests\Unit;

use App\Jobs\SyncWarehouseZohoStockJob as Job;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SyncWarehouseZohoStockJobProgressTest extends TestCase
{
    #[Test]
    public function progres_awal_idle_dan_tersimpan_terbatas_0_sampai_100(): void
    {
        Cache::forget(Job::progressKey('w1'));
        $this->assertSame('idle', Job::progress('w1')['status']);
        $this->assertFalse(Job::isRunning('w1'));

        Job::setProgress('w1', 'running', 250, 'x');
        $this->assertSame(100, Job::progress('w1')['percent']);
        $this->assertTrue(Job::isRunning('w1'));
    }

    #[Test]
    public function proses_tanpa_kabar_lebih_dari_10_menit_dianggap_macet(): void
    {
        Cache::put(Job::progressKey('w2'), ['status' => 'running', 'percent' => 30, 'message' => '', 'updated_at' => time() - 700], 60);
        $this->assertFalse(Job::isRunning('w2'));

        Job::setProgress('w2', 'done', 100, 'ok');
        $this->assertFalse(Job::isRunning('w2'));
    }

    #[Test]
    public function percobaan_ulang_antrean_tidak_menandai_gagal_saat_proses_asli_masih_jalan(): void
    {
        Job::setProgress('w3', 'running', 40, 'Mengambil batch');
        (new Job('w3'))->failed(new \RuntimeException('has been attempted too many times'));
        $this->assertSame('running', Job::progress('w3')['status']);

        Cache::put(Job::progressKey('w3'), ['status' => 'running', 'percent' => 40, 'message' => '', 'updated_at' => time() - 300], 60);
        (new Job('w3'))->failed(new \RuntimeException('mati'));
        $this->assertSame('failed', Job::progress('w3')['status']);
    }

    #[Test]
    public function progres_macet_dilaporkan_gagal(): void
    {
        Cache::put(Job::progressKey('w4'), ['status' => 'running', 'percent' => 10, 'message' => '', 'updated_at' => time() - 900], 60);
        $this->assertSame('failed', Job::progress('w4')['status']);
    }
}
