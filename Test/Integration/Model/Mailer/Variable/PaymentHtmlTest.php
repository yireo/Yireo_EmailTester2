<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Integration\Model\Mailer\Variable;

use Magento\Sales\Api\Data\OrderInterfaceFactory;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Yireo\EmailTester2\Model\Mailer\Variable\PaymentHtml;

/**
 * @magentoAppArea frontend
 */
class PaymentHtmlTest extends TestCase
{
    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testGetVariableRendersPaymentInfoBlock()
    {
        $order = Bootstrap::getObjectManager()->get(OrderInterfaceFactory::class)->create()
            ->loadByIncrementId('100000001');

        $target = Bootstrap::getObjectManager()->create(PaymentHtml::class);
        $target->setOrder($order);
        $target->setStoreId(1);

        $this->assertStringContainsString('Check / Money order', $target->getVariable());
    }
}
