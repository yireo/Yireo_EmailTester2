<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Integration\Model\Mailer\Variable;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Indexer\Product\Flat\State as ProductFlatState;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\Framework\Indexer\StateInterface;
use Magento\Framework\View\LayoutFactory;
use Magento\Framework\View\LayoutInterface;
use Magento\ProductAlert\Block\Email\Price;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\Data\OrderInterfaceFactory;
use Magento\Sales\Api\Data\OrderItemInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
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

    #[AppArea('frontend')]
    #[DbIsolation(true)]
    #[Config('catalog/frontend/flat_catalog_product', '1', 'store', 'default')]
    #[DataFixture(ProductFixture::class, ['name' => 'Default first product'], 'first')]
    #[DataFixture(ProductFixture::class, ['name' => 'Default second product'], 'second')]
    public function testBatchesScopedProductsAndReplaysEveryItemInOrder(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $fixtures = DataFixtureStorageManager::getStorage();
        $storeId = 1;
        $firstId = (int)$fixtures->get('first')->getId();
        $secondId = (int)$fixtures->get('second')->getId();

        $productRepository = $objectManager->get(ProductRepositoryInterface::class);
        $second = $productRepository->getById($secondId, false, $storeId);
        $second->setName('Store override');
        $objectManager->get(ProductResource::class)->saveAttribute($second, 'name');
        $productRepository->cleanCache();

        $block = $this->createMock(Price::class);
        $products = [];
        $block->expects($this->exactly(4))->method('addProduct')
            ->willReturnCallback(static function (Product $product) use (&$products): void {
                $products[] = [(int)$product->getId(), $product->getName(), $product->getShortDescription()];
            });
        $block->method('toHtml')->willReturn('rendered alert');

        $target = $this->createGrid($block, [
            $this->createItem($secondId),
            $this->createItem($firstId, 17),
            $this->createItem($secondId),
            $this->createItem($firstId),
        ]);
        $target->setStoreId(0);
        $storeManager = $objectManager->get(StoreManagerInterface::class);
        $currentStore = $storeManager->getStore()->getId();
        $storeManager->setCurrentStore($storeId);
        $resource = $objectManager->get(ResourceConnection::class);
        $flatIndexState = $objectManager->get(IndexerRegistry::class)->get(ProductFlatState::INDEXER_ID)->getState();
        $previousIndexStatus = $flatIndexState->getStatus();
        $flatIndexState->setStatus(StateInterface::STATUS_VALID);
        $profiler = $resource->getConnection()->getProfiler();
        $profiler->clear();
        $profiler->setEnabled(true);
        try {
            $result = $target->getVariables();
            $queries = $profiler->getQueryProfiles();
        } finally {
            $profiler->setEnabled(false);
            $profiler->clear();
            $storeManager->setCurrentStore($currentStore);
            $flatIndexState->setStatus($previousIndexStatus);
        }

        $this->assertSame('rendered alert', $result['alertGrid']);
        $this->assertSame([
            [$secondId, 'Store override', ''],
            [$firstId, 'Default first product', ''],
            [$secondId, 'Store override', ''],
            [$firstId, 'Default first product', ''],
        ], $products);
        $productTable = $resource->getTableName('catalog_product_entity');
        $productLookups = array_filter(
            $queries,
            static fn ($query) => str_contains($query->getQuery(), 'FROM `' . $productTable . '`')
        );
        $this->assertCount(1, $productLookups);
    }

    public function testMissingProductStillPreventsAlertRendering(): void
    {
        $block = $this->createMock(Price::class);
        $block->expects($this->never())->method('toHtml');
        $target = $this->createGrid($block, [$this->createItem(PHP_INT_MAX)]);

        $this->expectException(NoSuchEntityException::class);
        $target->getVariables();
    }

    private function createGrid(Price $block, array $items): AlertGrid
    {
        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('createBlock')->willReturn($block);
        $layoutFactory = $this->createStub(LayoutFactory::class);
        $layoutFactory->method('create')->willReturn($layout);
        $order = $this->createStub(OrderInterface::class);
        $order->method('getItems')->willReturn($items);

        $target = Bootstrap::getObjectManager()->create(AlertGrid::class, ['layoutFactory' => $layoutFactory]);
        $target->setStoreId(1);
        $target->setOrder($order);
        return $target;
    }

    private function createItem(int $productId, ?int $parentId = null): OrderItemInterface
    {
        $item = $this->createStub(OrderItemInterface::class);
        $item->method('getProductId')->willReturn($productId);
        $item->method('getParentItemId')->willReturn($parentId);
        return $item;
    }
}
