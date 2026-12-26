<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Unit\Model\Backend\Source;

use ArrayIterator;
use Magento\Email\Model\ResourceModel\Template\Collection;
use Magento\Email\Model\Template\Config;
use Magento\Framework\Data\OptionSourceInterface;
use Magento\Framework\DataObject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yireo\EmailTester2\Model\Backend\Source\Email;
use Yireo\EmailTester2\ViewModel\Options\EmailTemplateOptions;

class EmailTest extends TestCase
{
    public static function optionSourceDataProvider(): array
    {
        return [
            'backend source' => [Email::class],
            'view model' => [EmailTemplateOptions::class],
        ];
    }

    #[DataProvider('optionSourceDataProvider')]
    public function testBuiltInTemplatesAreListedWithoutGroupPrefix(string $className): void
    {
        $options = $this->createOptionSource($className, [])->toOptionArray();

        $this->assertSame([
            ['value' => '', 'label' => ''],
            ['value' => 'sales_email_order_template', 'label' => 'New Order', 'group' => 'Magento_Sales'],
            [
                'value' => 'sales_email_order_template/Vendor/theme',
                'label' => 'New Order (Vendor/theme)',
                'group' => 'Magento_Sales',
            ],
        ], $options);
    }

    #[DataProvider('optionSourceDataProvider')]
    public function testDatabaseTemplatesAreSortedAndBuiltInTemplatesGetGroupPrefix(string $className): void
    {
        $options = array_values($this->createOptionSource($className, [
            new DataObject(['template_id' => 2, 'template_code' => 'Zebra']),
            new DataObject(['template_id' => 3, 'template_code' => '', 'orig_template_code' => 'Apple']),
        ])->toOptionArray());

        $this->assertSame([
            ['value' => '', 'label' => ''],
            ['value' => 3, 'label' => 'Apple'],
            ['value' => 2, 'label' => 'Zebra'],
            ['value' => 'sales_email_order_template', 'label' => '[Magento_Sales] New Order', 'group' => 'Magento_Sales'],
            [
                'value' => 'sales_email_order_template/Vendor/theme',
                'label' => '[Magento_Sales] New Order (Vendor/theme)',
                'group' => 'Magento_Sales',
            ],
        ], $options);
    }

    #[DataProvider('optionSourceDataProvider')]
    public function testOptionsAreBuiltOnlyOnce(string $className): void
    {
        $emailConfig = $this->createMock(Config::class);
        $emailConfig->expects($this->once())->method('getAvailableTemplates')->willReturn($this->getBuiltInTemplates());

        $optionSource = new $className($this->createCollection([]), $emailConfig);

        $this->assertSame($optionSource->toOptionArray(), $optionSource->toOptionArray());
    }

    private function createOptionSource(string $className, array $templates): OptionSourceInterface
    {
        $emailConfig = $this->createStub(Config::class);
        $emailConfig->method('getAvailableTemplates')->willReturn($this->getBuiltInTemplates());

        return new $className($this->createCollection($templates), $emailConfig);
    }

    private function createCollection(array $templates): Collection
    {
        $collection = $this->createStub(Collection::class);
        $collection->method('count')->willReturn(count($templates));
        $collection->method('getIterator')->willReturnCallback(fn () => new ArrayIterator($templates));

        return $collection;
    }

    private function getBuiltInTemplates(): array
    {
        return [
            ['value' => 'sales_email_order_template', 'label' => 'New Order', 'group' => 'Magento_Sales'],
            ['value' => '', 'label' => 'Without value', 'group' => 'Magento_Sales'],
            [
                'value' => 'sales_email_order_template/Vendor/theme',
                'label' => 'New Order (Vendor/theme)',
                'group' => 'Magento_Sales',
            ],
        ];
    }
}
