<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Integration\Controller\Adminhtml\Index;

use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\TestCase\AbstractBackendController;

#[AppArea('adminhtml')]
class EntitySortTest extends AbstractBackendController
{
    /**
     * @magentoDataFixture Magento/Sales/_files/order_list.php
     */
    public function testOrderSelectShowsNewestOrderFirst(): void
    {
        $this->assertNewestFirst('order');
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/invoice_list.php
     */
    public function testInvoiceSelectShowsNewestInvoiceFirst(): void
    {
        $this->assertNewestFirst('invoice');
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/shipment_list.php
     */
    public function testShipmentSelectShowsNewestShipmentFirst(): void
    {
        $this->assertNewestFirst('shipment');
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/creditmemo_list.php
     */
    public function testCreditmemoSelectShowsNewestCreditmemoFirst(): void
    {
        $this->assertNewestFirst('creditmemo');
    }

    private function assertNewestFirst(string $entityType): void
    {
        $this->getRequest()->setMethod('GET')->setParam('entity_type', $entityType);
        $this->dispatch('backend/loki_admin_components/index/entity');
        $this->assertSame(200, $this->getResponse()->getHttpResponseCode());

        preg_match_all('/data-row-id="(\d+)"/', (string)$this->getResponse()->getBody(), $matches);
        $rowIds = array_map('intval', array_values(array_unique($matches[1])));
        $this->assertGreaterThan(1, count($rowIds), 'Expected multiple '.$entityType.' rows');

        $sortedRowIds = $rowIds;
        rsort($sortedRowIds);
        $this->assertSame($sortedRowIds, $rowIds);
    }
}
