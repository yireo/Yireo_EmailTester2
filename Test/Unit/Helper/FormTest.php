<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Unit\Helper;

use Magento\Backend\Model\Session;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;
use Yireo\EmailTester2\Config\Config;
use Yireo\EmailTester2\Helper\Form;

class FormTest extends TestCase
{
    public function testFormDataContainsConfiguredDefaults(): void
    {
        $this->assertSame([
            'store_id' => 1,
            'mail_from' => 'sender@example.com',
            'mail_to' => 'to@example.com',
            'template' => 'sales_email_order_template',
            'customer_id' => 11,
            'order_id' => 33,
            'product_id' => 22,
            'shipment_id' => 0,
            'invoice_id' => 0,
            'creditmemo_id' => 0,
        ], $this->createForm(null)->getFormData());
    }

    public function testSessionValuesOverrideOnlyKnownNonEmptyValues(): void
    {
        $data = $this->createForm([
            'mail_to' => 'session@example.com',
            'order_id' => 44,
            'customer_id' => 0,
            'template' => '',
            'unknown' => 'value',
        ])->getFormData();

        $this->assertSame('session@example.com', $data['mail_to']);
        $this->assertSame(44, $data['order_id']);
        $this->assertSame(11, $data['customer_id']);
        $this->assertSame('sales_email_order_template', $data['template']);
        $this->assertArrayNotHasKey('unknown', $data);
    }

    private function createForm(?array $sessionData): Form
    {
        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn('1');
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getDefaultStoreView')->willReturn($store);

        $session = $this->createMock(Session::class);
        $session->method('getData')->with('emailtester_values')->willReturn($sessionData);

        $config = $this->createStub(Config::class);
        $config->method('getDefaultSender')->willReturn('sender@example.com');
        $config->method('getDefaultEmail')->willReturn('to@example.com');
        $config->method('getDefaultTransactional')->willReturn('sales_email_order_template');
        $config->method('getDefaultCustomer')->willReturn(11);
        $config->method('getDefaultProduct')->willReturn(22);
        $config->method('getDefaultOrder')->willReturn(33);

        return new Form($storeManager, $session, $config);
    }
}
