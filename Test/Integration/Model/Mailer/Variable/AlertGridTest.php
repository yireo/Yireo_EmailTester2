<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Integration\Model\Mailer\Variable;

use Magento\Sales\Api\Data\OrderInterfaceFactory;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yireo\EmailTester2\Model\Mailer\Variable\AlertGrid;

class AlertGridTest extends TestCase
{
    public static function templateCodeDataProvider(): array
    {
        return [
            'stock alert' => ['catalog_productalert_email_stock_template', 'In stock alert!'],
            'price alert' => ['catalog_productalert_email_price_template', 'Price change alert!'],
        ];
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoAppIsolation enabled
     */
    #[DataProvider('templateCodeDataProvider')]
    public function testGetVariablesRendersGridWithOrderedProducts(string $templateCode, string $expectedText)
    {
        $order = Bootstrap::getObjectManager()->get(OrderInterfaceFactory::class)->create()
            ->loadByIncrementId('100000001');

        $target = Bootstrap::getObjectManager()->create(AlertGrid::class);
        $target->setStoreId(1);
        $target->setOrder($order);
        $target->setTemplateCode($templateCode);
        $alertGrid = $target->getVariables()['alertGrid'];

        $this->assertStringContainsString($expectedText, $alertGrid);
        $this->assertStringContainsString('Simple Product', $alertGrid);
    }
}
