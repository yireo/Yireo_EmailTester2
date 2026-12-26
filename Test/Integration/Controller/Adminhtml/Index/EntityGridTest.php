<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Integration\Controller\Adminhtml\Index;

use Loki\AdminComponents\Grid\StateManager;
use Magento\Framework\App\ResourceConnection;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractBackendController;
use PHPUnit\Framework\Attributes\DataProvider;

#[AppArea('adminhtml')]
#[DbIsolation(true)]
class EntityGridTest extends AbstractBackendController
{
    private const PAGE_SIZE = 2;

    public static function gridCases(): iterable
    {
        $cases = [
            'document number' => ['DOC', '', 1, [1], 1],
            'order number' => ['ORDER', '', 1, [2], 1],
            'billing name' => ['bILLING', '', 1, [3], 1],
            'literal wildcard characters' => ['%_', '', 1, [2], 1],
            'no results' => ['unmatched', '', 1, [], 0],
            'default sort first page' => ['needle', '', 1, [4, 3], 3],
            'default sort second page' => ['needle', '', 2, [1], 3],
            'billing sort ascending first page' => ['needle', 'ASC', 1, [3, 1], 3],
            'billing sort ascending second page' => ['needle', 'ASC', 2, [4], 3],
            'billing sort descending' => ['needle', 'DESC', 1, [4, 1], 3],
        ];

        foreach (['shipment', 'invoice', 'creditmemo'] as $type) {
            foreach ($cases as $name => $case) {
                yield "$type $name" => [$type, ...$case];
            }
        }
    }

    #[DataProvider('gridCases')]
    public function testPickerSearchSortAndPagination(
        string $type,
        string $search,
        string $sortDirection,
        int $page,
        array $expectedRows,
        int $expectedTotal
    ): void {
        $ids = $this->insertGridRows($type);
        $state = $this->_objectManager->get(StateManager::class)->get('loki_admin_components_entity_'.$type);
        $state->setSearch($search);
        $state->setSorting($sortDirection === '' ? '' : 'billing_name', $sortDirection);
        $state->setLimit(self::PAGE_SIZE);
        $state->setPage($page);
        // The pager uses the previous response's total to validate the requested page.
        $state->setTotalItems(count($ids));

        $this->getRequest()->setMethod('GET')->setParam('entity_type', $type);
        $this->dispatch('backend/loki_admin_components/index/entity');

        self::assertSame(200, $this->getResponse()->getHttpResponseCode());
        preg_match_all('/data-row-id="(\d+)"/', (string)$this->getResponse()->getBody(), $matches);
        self::assertSame(
            array_map(static fn (int $row): int => $ids[$row], $expectedRows),
            array_map('intval', $matches[1])
        );
        self::assertSame($expectedTotal, $state->getTotalItems());
        self::assertSame((int)ceil($expectedTotal / self::PAGE_SIZE), $state->getTotalPages());
        self::assertSame($page, $state->getPage());
    }

    private function insertGridRows(string $type): array
    {
        $resource = $this->_objectManager->get(ResourceConnection::class);
        $connection = $resource->getConnection('sales');
        $table = $resource->getTableName('sales_'.$type.'_grid');
        // Sort by billing name differently from both ascending and descending entity IDs.
        $rows = [
            1 => ['X-DOC-needle-1', 'A-101-Z', 'Mia Example'],
            2 => ['X-202-Z', 'A-ORDER%_-Z', 'Bea Example'],
            3 => ['X-303-Z', 'A-303-Z', 'Ada Billing needle'],
            4 => ['X-404-Z', 'A-needle-Z', 'Zoe needle Example'],
        ];

        $lastId = (int)$connection->fetchOne($connection->select()->from($table, 'MAX(entity_id)'));
        $ids = [];
        foreach ($rows as $row => [$documentNumber, $orderNumber, $billingName]) {
            $ids[$row] = $lastId + $row;
            $connection->insert($table, [
                'entity_id' => $ids[$row],
                'increment_id' => $documentNumber,
                'order_id' => $ids[$row],
                'order_increment_id' => $orderNumber,
                'billing_name' => $billingName,
                'customer_name' => $billingName,
            ]);
        }

        return $ids;
    }
}
