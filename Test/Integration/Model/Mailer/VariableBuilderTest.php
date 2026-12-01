<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Integration\Model\Mailer;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Model\Data\CustomerSecure;
use Magento\Sales\Api\Data\InvoiceInterface;
use Magento\Sales\Api\Data\OrderInterfaceFactory;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\ResourceModel\Order as OrderResource;
use Magento\Store\Api\Data\StoreInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Yireo\EmailTester2\Model\Mailer\Variable\Customer as CustomerVariable;
use Yireo\EmailTester2\Model\Mailer\VariableBuilder;

/**
 * @magentoAppArea frontend
 */
class VariableBuilderTest extends TestCase
{
    /**
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testGetVariablesReturnsAllVariablesForAnOrderEmail()
    {
        $objectManager = Bootstrap::getObjectManager();
        $order = $objectManager->get(OrderInterfaceFactory::class)->create()->loadByIncrementId('100000001');
        $customer = $objectManager->get(CustomerRepositoryInterface::class)->get('customer@example.com');
        $product = $objectManager->get(ProductRepositoryInterface::class)->get('simple');

        $variableBuilder = $objectManager->create(VariableBuilder::class);
        $variableBuilder->setData([
            'store_id' => 1,
            'order_id' => (int)$order->getEntityId(),
            'customer_id' => (int)$customer->getId(),
            'product_id' => (int)$product->getId(),
            'template' => 'sales_email_order_template',
            'template_code' => 'sales_email_order_template',
        ]);
        $variables = $variableBuilder->getVariables();

        $this->assertInstanceOf(StoreInterface::class, $variables['store']);
        $this->assertInstanceOf(Order::class, $variables['order']);
        $this->assertSame('100000001', $variables['order']->getIncrementId());
        $this->assertInstanceOf(InvoiceInterface::class, $variables['invoice']);
        $this->assertSame($order->getBillingAddress()->getId(), $variables['billing']->getId());
        $this->assertNotEmpty($variables['payment_html']);
        $this->assertNotEmpty($variables['formattedBillingAddress']);
        $this->assertInstanceOf(ProductInterface::class, $variables['product']);
        $this->assertSame('simple', $variables['product']->getSku());
        $this->assertSame('sales_email_order_template', $variables['template']);
        $this->assertSame('Dummy Checkout', $variables['checkoutType']);
        $this->assertArrayHasKey('alertGrid', $variables);

        $this->assertInstanceOf(CustomerSecure::class, $variables['customer']);
        $this->assertSame('customer@example.com', $variables['customerEmail']);
        $this->assertSame(CustomerVariable::DUMMY_RP_TOKEN, $variables['customer']->getData('rp_token'));
        $this->assertNull($variables['customer']->getData('password_hash'));
    }

    /**
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoDataFixture Magento/Catalog/_files/product_simple_duplicated.php
     */
    public function testGetVariablesDerivesCustomerAndProductFromGuestOrder()
    {
        $objectManager = Bootstrap::getObjectManager();
        $order = $objectManager->get(OrderInterfaceFactory::class)->create()->loadByIncrementId('100000001');
        $order->setCustomerId(null);
        $order->setCustomerIsGuest(true);
        $order->setCustomerEmail('grace.guest@example.com');
        $order->setCustomerFirstname('Grace');
        $order->setCustomerLastname('Guest');
        $orderedProduct = $objectManager->get(ProductRepositoryInterface::class)->get('simple-1');
        foreach ($order->getAllItems() as $item) {
            $item->setProductId($orderedProduct->getId());
            $item->setSku('simple-1');
        }
        $objectManager->get(OrderResource::class)->save($order);

        $variableBuilder = $objectManager->create(VariableBuilder::class);
        $variableBuilder->setData([
            'store_id' => 1,
            'order_id' => (int)$order->getEntityId(),
            'template' => 'customer_password_forgot_email_template',
            'template_code' => 'customer_password_forgot_email_template',
        ]);
        $variables = $variableBuilder->getVariables();

        $this->assertInstanceOf(CustomerSecure::class, $variables['customer']);
        $this->assertSame('grace.guest@example.com', $variables['customerEmail']);
        $this->assertSame('Grace Guest', $variables['customerName']);
        $this->assertNull($variables['customer']->getId());
        $this->assertSame(CustomerVariable::DUMMY_RP_TOKEN, $variables['customer']->getData('rp_token'));

        $this->assertInstanceOf(ProductInterface::class, $variables['product']);
        $this->assertSame('simple-1', $variables['product']->getSku());
    }
}
