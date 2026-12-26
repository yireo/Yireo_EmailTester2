<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\ViewModel;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\View\Element\Block\ArgumentInterface;

class Form implements ArgumentInterface
{
    public function __construct(
        private readonly ResourceConnection $resourceConnection
    ) {
    }

    public function hasCustomers(): bool
    {
        return $this->hasEntity('customer_entity', ResourceConnection::DEFAULT_CONNECTION);
    }

    public function hasProducts(): bool
    {
        return $this->hasEntity('catalog_product_entity', 'catalog');
    }

    public function hasOrders(): bool
    {
        return $this->hasEntity('sales_order', 'sales');
    }

    private function hasEntity(string $table, string $resourceName): bool
    {
        $connection = $this->resourceConnection->getConnection($resourceName);
        $select = $connection->select()
            ->from($this->resourceConnection->getTableName($table, $resourceName), 'entity_id')
            ->limit(1);

        return $connection->fetchOne($select) !== false;
    }
}
