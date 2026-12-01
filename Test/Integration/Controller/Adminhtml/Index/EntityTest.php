<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Integration\Controller\Adminhtml\Index;

use Magento\Framework\Acl\Builder as AclBuilder;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\TestCase\AbstractBackendController;
use PHPUnit\Framework\Attributes\DataProvider;

#[AppArea('adminhtml')]
class EntityTest extends AbstractBackendController
{
    public static function documentTypes(): array
    {
        return [
            'shipment' => ['shipment', 'Magento_Sales::shipment'],
            'invoice' => ['invoice', 'Magento_Sales::sales_invoice'],
            'credit memo' => ['creditmemo', 'Magento_Sales::sales_creditmemo'],
        ];
    }

    #[DataProvider('documentTypes')]
    public function testAclHasAccess(string $entityType = 'shipment'): void
    {
        $this->dispatchEntity($entityType);

        $this->assertSame(200, $this->getResponse()->getHttpResponseCode());
        $this->assertStringContainsString(
            "entityType: '$entityType'",
            (string)$this->getResponse()->getBody()
        );
    }

    #[DataProvider('documentTypes')]
    public function testAclNoAccess(
        string $entityType = 'shipment',
        string $resource = 'Magento_Sales::shipment'
    ): void {
        $acl = $this->_objectManager->get(AclBuilder::class)->getAcl();
        $acl->deny($this->_auth->getUser()->getRoles(), $resource);

        $this->dispatchEntity($entityType);

        $this->assertSame(403, $this->getResponse()->getHttpResponseCode());
        $this->assertStringContainsString(
            'You are not allowed to select this type of entity.',
            (string)$this->getResponse()->getBody()
        );
    }

    private function dispatchEntity(string $entityType): void
    {
        $this->getRequest()->setMethod('GET')->setParam('entity_type', $entityType);
        $this->dispatch('backend/loki_admin_components/index/entity');
    }
}
