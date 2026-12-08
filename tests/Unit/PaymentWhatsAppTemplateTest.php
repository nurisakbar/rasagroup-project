<?php

namespace Tests\Unit;

use App\Helpers\WACloudHelper;
use App\Models\Order;
use App\Models\User;
use App\Services\MetaWhatsAppService;
use Tests\TestCase;

class PaymentWhatsAppTemplateTest extends TestCase
{
    public function test_buyer_gets_no_whatsapp_without_buyer_template(): void
    {
        config(['services.meta_wa.payment_template' => null]);
        $this->mock(MetaWhatsAppService::class, function ($mock) {
            $mock->shouldReceive('isConfigured')->andReturn(true);
            $mock->shouldNotReceive('sendTemplate');
        });

        $order = new Order();
        $order->setRelation('user', new User(['phone' => '081200000000']));

        $this->assertNull(WACloudHelper::sendPaymentNotification($order));
    }
}
