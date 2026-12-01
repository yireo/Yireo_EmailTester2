<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Integration\Form;

use Loki\AdminComponents\Form\Field\FieldType\Combobox;
use Loki\AdminComponents\Ui\Button\Button;
use Magento\Backend\Model\Session;
use Magento\Framework\AuthorizationInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yireo\EmailTester2\Form\Field\FieldType\CreditmemoSelect;
use Yireo\EmailTester2\Form\Field\FieldType\InvoiceSelect;
use Yireo\EmailTester2\Form\Field\FieldType\ShipmentSelect;
use Yireo\EmailTester2\Form\FormProvider;

/**
 * @magentoAppArea adminhtml
 */
class FormProviderTest extends TestCase
{
    public function testFormContainsAllFieldsets()
    {
        $form = $this->createFormProvider([])->getForm();

        $fields = [];
        foreach ($form->getFieldsets() as $fieldset) {
            /** @var Fieldset $fieldset */
            foreach ($fieldset->getFields() as $field) {
                $fields[$fieldset->getCode()][] = $field->getCode();
            }
        }

        $this->assertSame([
            'base' => ['mail_from', 'mail_to', 'store_id', 'template'],
            'customer' => ['customer_id'],
            'product' => ['product_id'],
            'order' => ['order_id'],
            'documents' => ['shipment_id', 'invoice_id', 'creditmemo_id'],
        ], $fields);
    }

    public static function aclDataProvider(): array
    {
        return [
            'all resources' => [['Yireo_EmailTester2::send', 'Yireo_EmailTester2::preview'], ['send', 'preview']],
            'only preview' => [['Yireo_EmailTester2::preview'], ['preview']],
            'only send' => [['Yireo_EmailTester2::send'], ['send']],
            'no resources' => [[], []],
        ];
    }

    public function testDocumentsFieldsetUsesOptionalSalesDocumentPickers(): void
    {
        $expectedTypes = [
            'shipment_id' => ShipmentSelect::class,
            'invoice_id' => InvoiceSelect::class,
            'creditmemo_id' => CreditmemoSelect::class,
        ];
        $actualTypes = [];

        foreach ($this->createFormProvider([])->getForm()->getFieldsets() as $fieldset) {
            if ($fieldset->getCode() !== 'documents') {
                continue;
            }

            foreach ($fieldset->getFields() as $field) {
                $this->assertFalse($field->isRequired(), $field->getCode());
                $actualTypes[$field->getCode()] = $field->getFieldType()::class;
            }
        }

        $this->assertSame($expectedTypes, $actualTypes);
    }

    public function testTemplateIsSearchableAndCustomerAndProductDefaultToTheOrder(): void
    {
        $fields = [];
        foreach ($this->createFormProvider([])->getForm()->getFieldsets() as $fieldset) {
            foreach ($fieldset->getFields() as $field) {
                $fields[$field->getCode()] = $field;
            }
        }

        $this->assertInstanceOf(Combobox::class, $fields['template']->getFieldType());
        $this->assertTrue($fields['template']->isRequired());
        $this->assertContains(
            'sales_email_order_template',
            array_column($fields['template']->getFieldType()->getFlatOptions(), 'value')
        );
        $this->assertFalse($fields['customer_id']->isRequired());
        $this->assertFalse($fields['product_id']->isRequired());
        $this->assertTrue($fields['order_id']->isRequired());
    }

    #[DataProvider('aclDataProvider')]
    public function testButtonsDependOnAcl(array $allowedResources, array $expectedMethods)
    {
        $buttons = $this->createFormProvider($allowedResources)->getForm()->getButtons();

        $this->assertSame($expectedMethods, array_values(array_map(fn (Button $button) => $button->getMethod(), $buttons)));
    }

    /**
     * @magentoConfigFixture default/emailtester2/settings/default_email default@example.com
     * @magentoConfigFixture current_store emailtester2/settings/default_email default@example.com
     */
    public function testItemContainsDefaultsAndSessionValues()
    {
        $session = Bootstrap::getObjectManager()->get(Session::class);
        $session->setEmailtesterValues(['order_id' => 42, 'template' => 'sales_email_order_template']);

        try {
            $item = $this->createFormProvider([])->getItem(0);
        } finally {
            $session->unsEmailtesterValues();
        }

        $this->assertSame('default@example.com', $item->getData('mail_to'));
        $this->assertSame(42, $item->getData('order_id'));
        $this->assertSame('sales_email_order_template', $item->getData('template'));
    }

    private function createFormProvider(array $allowedResources): FormProvider
    {
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnCallback(
            fn (string $resource) => in_array($resource, $allowedResources, true)
        );

        return Bootstrap::getObjectManager()->create(FormProvider::class, ['authorization' => $authorization]);
    }
}
