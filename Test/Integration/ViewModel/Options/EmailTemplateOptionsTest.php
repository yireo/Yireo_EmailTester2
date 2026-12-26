<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Integration\ViewModel\Options;

use Magento\Email\Model\ResourceModel\Template\Collection;
use Magento\Email\Model\Template;
use Magento\Framework\DB\Select;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yireo\EmailTester2\Model\Backend\Source\Email;
use Yireo\EmailTester2\ViewModel\Options\EmailTemplateOptions;

/**
 * @magentoAppArea adminhtml
 */
class EmailTemplateOptionsTest extends TestCase
{
    public static function optionSourceDataProvider(): array
    {
        return [
            'view model' => [EmailTemplateOptions::class],
            'backend source' => [Email::class],
        ];
    }

    #[DataProvider('optionSourceDataProvider')]
    public function testBuiltInTemplatesAreListed(string $className)
    {
        $values = $this->getValues($className);

        $this->assertSame('', $values[0]);
        $this->assertContains('sales_email_order_template', $values);
        $this->assertContains('customer_password_forgot_email_template', $values);
        $this->assertContains('catalog_productalert_email_stock_template', $values);
    }

    /**
     * @magentoDbIsolation enabled
     */
    #[DataProvider('optionSourceDataProvider')]
    public function testDatabaseTemplateIsListedWithItsId(string $className)
    {
        $template = Bootstrap::getObjectManager()->create(Template::class);
        $template->setData([
            'template_code' => 'EmailTester2 options template',
            'template_text' => 'Hello',
            'template_type' => Template::TYPE_HTML,
            'orig_template_code' => 'sales_email_order_template',
        ]);
        $template->save();

        $objectManager = Bootstrap::getObjectManager();
        $options = $objectManager->create($className, [
            'emailTemplateCollection' => $objectManager->create(Collection::class),
        ])->toOptionArray();

        $this->assertSame(
            ['value' => $template->getId(), 'label' => 'EmailTester2 options template'],
            $options['EmailTester2 options template']
        );
        $labels = array_column($options, 'label');
        $this->assertNotEmpty(array_filter($labels, fn ($label) => str_starts_with((string)$label, '[Magento_Sales] ')));
    }

    #[DataProvider('optionSourceDataProvider')]
    public function testOnlyDatabaseOptionColumnsAreSelected(string $className): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $collection = $objectManager->create(Collection::class);
        $objectManager->create($className, ['emailTemplateCollection' => $collection])->toOptionArray();

        $this->assertSame(
            ['template_id', 'template_code', 'orig_template_code'],
            array_column($collection->getSelect()->getPart(Select::COLUMNS), 1)
        );
    }

    private function getValues(string $className): array
    {
        $options = Bootstrap::getObjectManager()->create($className)->toOptionArray();

        return array_map(fn (array $option) => (string)$option['value'], array_values($options));
    }
}
