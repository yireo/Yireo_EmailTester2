<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Integration\Controller\Adminhtml\Index;

use Magento\Framework\App\Request\Http;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Message\MessageInterface;
use Magento\TestFramework\TestCase\AbstractBackendController;
use PHPUnit\Framework\Attributes\DataProvider;
use Yireo\EmailTester2\ViewModel\Form;

/**
 * @magentoAppArea adminhtml
 * @magentoDbIsolation enabled
 */
class PrerequisiteTest extends AbstractBackendController
{
    private const ENTITIES = [
        'customers' => ['customer_entity', 'hasCustomers'],
        'products' => ['catalog_product_entity', 'hasProducts'],
        'orders' => ['sales_order', 'hasOrders'],
    ];

    protected $resource = 'Yireo_EmailTester2::index';
    protected $uri = 'backend/emailtester/index/index';

    public static function missingEntityByAction(): iterable
    {
        foreach (array_keys(self::ENTITIES) as $entity) {
            foreach (['index', 'preview', 'send'] as $action) {
                yield "$action without $entity" => [$action, $entity];
            }
        }
    }

    /**
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    #[DataProvider('missingEntityByAction')]
    public function testMissingEntityTriggersTheExistingWarning(string $action, string $missingEntity): void
    {
        $resource = $this->_objectManager->get(ResourceConnection::class);
        $connection = $resource->getConnection();
        $connection->delete($resource->getTableName(self::ENTITIES[$missingEntity][0]));

        foreach (self::ENTITIES as $entity => [$table]) {
            $select = $connection->select()->from($resource->getTableName($table), 'entity_id')->limit(1);
            self::assertSame($entity !== $missingEntity, $connection->fetchOne($select) !== false, $entity);
        }

        $this->requestEmailAction($action);

        if ($action === 'index') {
            self::assertSame(200, $this->getResponse()->getHttpResponseCode());
            $body = (string)$this->getResponse()->getBody();
            foreach (array_keys(self::ENTITIES) as $entity) {
                self::assertSame(
                    $entity === $missingEntity,
                    str_contains($body, "Please add some $entity to your shop first"),
                    "Unexpected warning state for $entity"
                );
            }
            return;
        }

        $this->assertRedirect($this->logicalAnd(
            $this->stringContains('emailtester/index/index'),
            $this->logicalNot($this->stringContains('form_id/0'))
        ));
        $this->assertSessionMessages(
            $this->containsEqual('You have not added the required customers, products or orders yet'),
            MessageInterface::TYPE_WARNING
        );
    }

    public static function entityChecks(): iterable
    {
        yield from self::ENTITIES;
    }

    /**
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    #[DataProvider('entityChecks')]
    public function testPrerequisiteOnlySelectsOneId(string $table, string $method): void
    {
        $form = $this->_objectManager->get(Form::class);
        $resource = $this->_objectManager->get(ResourceConnection::class);
        $connection = $resource->getConnection();
        $table = $resource->getTableName($table);
        $profiler = $connection->getProfiler();
        $enabled = $profiler->getEnabled();

        foreach ([true, false] as $expected) {
            $profiler->clear()->setEnabled(true);
            try {
                $exists = $form->$method();
                $queries = array_map(
                    static fn ($profile) => $profile->getQuery(),
                    $profiler->getQueryProfiles() ?: []
                );
            } finally {
                $profiler->clear()->setEnabled($enabled);
            }

            self::assertSame($expected, $exists);
            self::assertSame(["SELECT `{$table}`.`entity_id` FROM `{$table}` LIMIT 1"], $queries);

            if ($expected) {
                $connection->delete($table);
            }
        }
    }

    /**
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store trans_email/ident_sales/email sales@example.com
     */
    public function testSendStillRejectsAnUnknownSelectedOrder(): void
    {
        $this->requestEmailAction('send', ['order_id' => 999999, 'mail_from' => 'sales@example.com']);

        $this->assertRedirect($this->stringContains('emailtester/index/index/form_id/0'));
        $this->assertSessionMessages(
            $this->containsEqual('Order with ID 999999 does not exist'),
            MessageInterface::TYPE_ERROR
        );
    }

    private function requestEmailAction(string $action, array $overrides = []): void
    {
        $params = array_replace([
            'template' => 'sales_email_order_template',
            'store_id' => 1,
            'mail_to' => 'recipient@example.com',
        ], $overrides);
        if ($action === 'send') {
            $this->getRequest()->setMethod(Http::METHOD_POST);
            $this->getRequest()->setPostValue($params + [
                'form_key' => $this->_objectManager->get(FormKey::class)->getFormKey(),
            ]);
        } else {
            $this->getRequest()->setParams($params);
        }

        $this->dispatch("backend/emailtester/index/$action");
    }
}
