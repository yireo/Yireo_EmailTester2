<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Integration\Model\Mailer\Variable;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Api\Data\OrderInterfaceFactory;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Yireo\EmailTester2\Model\Mailer\Variable\Order;

class OrderTest extends TestCase
{
    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testGetVariablesReturnsOrderOfGivenId()
    {
        $order = $this->getFixtureOrder();

        $target = Bootstrap::getObjectManager()->create(Order::class);
        $target->setOrderId((int)$order->getEntityId());
        $variables = $target->getVariables();

        $this->assertSame('100000001', $variables['order']->getIncrementId());
        $this->assertSame($variables['order'], $variables['order_data']);
        $this->assertEquals($order->getEntityId(), $variables['order_id']);
        $this->assertSame(
            $order->getCustomerFirstname() . ' ' . $order->getCustomerLastname(),
            $variables['order']->getCustomerName()
        );
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testGetVariablesRejectsUnknownOrderId()
    {
        $target = Bootstrap::getObjectManager()->create(Order::class);
        $target->setOrderId(999999);

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Order with ID 999999 does not exist');
        $target->getVariables();
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testGetVariablesFallsBackToFirstOrder()
    {
        $variables = Bootstrap::getObjectManager()->create(Order::class)->getVariables();

        $this->assertSame('100000001', $variables['order']->getIncrementId());
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoDataFixture Magento/Catalog/_files/product_virtual.php
     */
    public function testSelectedProductReplacesProductOfOrderItems()
    {
        $objectManager = Bootstrap::getObjectManager();
        $product = $objectManager->get(ProductRepositoryInterface::class)->get('virtual-product');

        $target = $objectManager->create(Order::class);
        $target->setOrderId((int)$this->getFixtureOrder()->getEntityId());
        $target->setProductId((int)$product->getId());
        $target->setStoreId(1);
        $order = $target->getVariables()['order'];

        foreach ($order->getItems() as $item) {
            $this->assertEquals($product->getId(), $item->getProductId());
            $this->assertSame($product->getName(), $item->getName());
            $this->assertSame('virtual-product', $item->getSku());
        }

        $this->assertTrue((bool)$order->getIsVirtual());
        $this->assertFalse((bool)$order->getIsNotVirtual());
    }

    private function getFixtureOrder(): \Magento\Sales\Model\Order
    {
        return Bootstrap::getObjectManager()->get(OrderInterfaceFactory::class)->create()
            ->loadByIncrementId('100000001');
    }
}
