<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Integration\Model\Mailer\Variable;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Api\Data\OrderInterfaceFactory;
use Magento\Sales\Api\OrderRepositoryInterface;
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
        $this->assertFalse($order->getData('is_not_virtual'));
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoDataFixture Magento/Catalog/_files/product_simple.php
     */
    public function testSelectedPhysicalProductMakesVirtualOrderNonVirtual()
    {
        $objectManager = Bootstrap::getObjectManager();
        $product = $objectManager->get(ProductRepositoryInterface::class)->get('simple');
        $fixtureOrder = $this->getFixtureOrder();
        $fixtureOrder->setIsVirtual(1);
        Bootstrap::getObjectManager()->get(OrderRepositoryInterface::class)->save($fixtureOrder);

        $target = $objectManager->create(Order::class);
        $target->setOrderId((int)$fixtureOrder->getEntityId());
        $target->setProductId((int)$product->getId());
        $target->setStoreId(1);
        $order = $target->getVariables()['order_data'];

        $this->assertFalse((bool)$order->getIsVirtual());
        $this->assertTrue($order->getData('is_not_virtual'));
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testPhysicalOrderWithoutSelectedProductExposesIsNotVirtualToTemplates()
    {
        $target = Bootstrap::getObjectManager()->create(Order::class);
        $target->setOrderId((int)$this->getFixtureOrder()->getEntityId());
        $order = $target->getVariables()['order_data'];

        $this->assertFalse((bool)$order->getIsVirtual());
        $this->assertTrue($order->getData('is_not_virtual'));
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testVirtualOrderWithoutSelectedProductKeepsItsVirtualFlag()
    {
        $fixtureOrder = $this->getFixtureOrder();
        $fixtureOrder->setIsVirtual(1);
        Bootstrap::getObjectManager()->get(OrderRepositoryInterface::class)->save($fixtureOrder);

        $target = Bootstrap::getObjectManager()->create(Order::class);
        $target->setOrderId((int)$fixtureOrder->getEntityId());
        $order = $target->getVariables()['order_data'];

        $this->assertTrue((bool)$order->getIsVirtual());
        $this->assertFalse($order->getData('is_not_virtual'));
    }

    private function getFixtureOrder(): \Magento\Sales\Model\Order
    {
        return Bootstrap::getObjectManager()->get(OrderInterfaceFactory::class)->create()
            ->loadByIncrementId('100000001');
    }
}
