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
}
