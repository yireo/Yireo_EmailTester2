<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Integration\Model\Mailer\Variable;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Sales\Api\Data\OrderInterfaceFactory;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Yireo\EmailTester2\Model\Mailer\Variable\Invoice;

class InvoiceTest extends TestCase
{
    /**
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testGetVariablesReturnsInvoiceOfOrder()
    {
        $order = $this->getFixtureOrder();
        $invoiceIds = array_keys($order->getInvoiceCollection()->getItems());
        $this->assertNotEmpty($invoiceIds);

        $target = Bootstrap::getObjectManager()->create(Invoice::class);
        $target->setOrder($order);
        $variables = $target->getVariables();

        $this->assertContains((int)$variables['invoice_id'], array_map('intval', $invoiceIds));
        $this->assertEquals($order->getEntityId(), $variables['invoice']->getOrderId());
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testGetVariablesThrowsForOrderWithoutInvoice()
    {
        $target = Bootstrap::getObjectManager()->create(Invoice::class);
        $target->setOrder($this->getFixtureOrder());

        $this->expectException(NoSuchEntityException::class);
        $target->getVariables();
    }

    private function getFixtureOrder(): \Magento\Sales\Model\Order
    {
        return Bootstrap::getObjectManager()->get(OrderInterfaceFactory::class)->create()
            ->loadByIncrementId('100000001');
    }
}
