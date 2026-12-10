<?php
namespace Yireo\EmailTester2\Test\Integration;

use Loki\AdminComponents\Controller\Adminhtml\Index\Entity;
use Loki\AdminComponents\Form\Field\FieldTypeProvider;
use Magento\Backend\Model\Menu\Config as MenuConfig;
use Magento\Framework\Acl\AclResource\ProviderInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Logger\Monolog;
use Magento\Store\Model\ScopeInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Yireo\EmailTester2\Form\Field\FieldType\CreditmemoSelect;
use Yireo\EmailTester2\Form\Field\FieldType\InvoiceSelect;
use Yireo\EmailTester2\Form\Field\FieldType\ShipmentSelect;
use Yireo\EmailTester2\Model\Mailer;
use Yireo\EmailTester2\Model\TransportBuilder;

class DiTest extends TestCase
{
    /**
     * Test whether fetching the mailer through the Object Manager works
     */
    public function testMailerTransportBuilder()
    {
        /** @var Mailer $mailer */
        $mailer = Bootstrap::getObjectManager()->create(Mailer::class);
        $this->assertEquals(get_class($mailer), Mailer::class);

        $this->assertInstanceOf(TransportBuilder::class, $this->getProperty($mailer, 'transportBuilder'));

        $logger = $this->getProperty($mailer, 'logger');
        $this->assertInstanceOf(Monolog::class, $logger);
        $this->assertStringEndsWith('yireo_emailtester2.log', $logger->getHandlers()[0]->getUrl());
    }

    public function testAclResourcesAreDeclared()
    {
        $resources = $this->flattenResources(
            Bootstrap::getObjectManager()->get(ProviderInterface::class)->getAclResources()
        );

        foreach (['index', 'preview', 'send', 'config'] as $resource) {
            $this->assertContains('Yireo_EmailTester2::' . $resource, $resources);
        }
    }

    /**
     * @magentoAppArea adminhtml
     */
    public function testMenuItemIsDeclared()
    {
        $menuItem = Bootstrap::getObjectManager()->get(MenuConfig::class)->getMenu()->get('Yireo_EmailTester2::index');

        $this->assertNotNull($menuItem);
        $this->assertSame('Yireo_EmailTester2::index', $menuItem->toArray()['resource']);
        $this->assertStringContainsString('emailtester/index/index', $menuItem->getAction());
    }

    public function testDefaultConfiguration()
    {
        $scopeConfig = Bootstrap::getObjectManager()->get(ScopeConfigInterface::class);

        foreach (['limit_product', 'limit_customer', 'limit_order'] as $path) {
            $this->assertSame('50', (string)$scopeConfig->getValue('emailtester2/settings/' . $path, ScopeInterface::SCOPE_STORE));
        }

        $this->assertSame('0', (string)$scopeConfig->getValue('emailtester2/settings/debug', ScopeInterface::SCOPE_STORE));
    }

    public function testSalesDocumentFieldTypesAreRegistered(): void
    {
        $provider = Bootstrap::getObjectManager()->get(FieldTypeProvider::class);

        $this->assertInstanceOf(ShipmentSelect::class, $provider->getFieldTypeByCode('shipment_select'));
        $this->assertInstanceOf(InvoiceSelect::class, $provider->getFieldTypeByCode('invoice_select'));
        $this->assertInstanceOf(CreditmemoSelect::class, $provider->getFieldTypeByCode('creditmemo_select'));
    }

    #[AppArea('adminhtml')]
    public function testSalesDocumentEntityTypesAreRegisteredAlongsideDefaultEntityTypes(): void
    {
        $controller = Bootstrap::getObjectManager()->create(Entity::class);
        $entityTypes = (new ReflectionProperty(Entity::class, 'entityTypes'))->getValue($controller);

        $expectedResources = [
            'shipment' => 'Magento_Sales::shipment',
            'invoice' => 'Magento_Sales::sales_invoice',
            'creditmemo' => 'Magento_Sales::sales_creditmemo',
            'customer' => 'Magento_Customer::manage',
            'order' => 'Magento_Sales::sales_order',
            'product' => 'Magento_Catalog::products',
        ];

        foreach ($expectedResources as $entityType => $resource) {
            $this->assertSame($resource, $entityTypes[$entityType] ?? null, $entityType);
        }
    }

    private function getProperty(object $object, string $name): mixed
    {
        return (new ReflectionProperty($object, $name))->getValue($object);
    }

    private function flattenResources(array $resources): array
    {
        $ids = [];
        foreach ($resources as $resource) {
            $ids[] = $resource['id'];
            $ids = array_merge($ids, $this->flattenResources($resource['children'] ?? []));
        }

        return $ids;
    }
}
