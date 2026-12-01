<?php

declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Unit\Form\Field\FieldType;

use Loki\AdminComponents\Form\Field\Field;
use Magento\Sales\Api\Data\InvoiceInterface;
use Magento\Sales\Api\InvoiceRepositoryInterface;
use PHPUnit\Framework\TestCase;
use Yireo\EmailTester2\Form\Field\FieldType\InvoiceSelect;

final class InvoiceSelectTest extends TestCase
{
    public function testPrepareFieldConfiguresInvoicePicker(): void
    {
        $repository = $this->createStub(InvoiceRepositoryInterface::class);
        $picker = new InvoiceSelect($repository);
        $field = new Field();

        $this->assertSame($field, $picker->prepareField($field));
        $this->assertSame($repository, $field->getProvider());
        $this->assertSame('sales_order_invoice_grid', $field->getNamespace());
        $this->assertSame('Magento_Sales::sales_invoice', $field->getData('acl_resource'));
        $this->assertSame('invoice', $field->getData('entity_type'));
        $this->assertSame('Select invoice', $field->getButtonLabel());
        $this->assertSame('created_at', $field->getData('sort_field'));
        $this->assertSame('DESC', $field->getData('sort_direction'));
    }

    public function testInvoicePickerFormatsPreviewAndUsesEntitySelectTemplate(): void
    {
        $picker = new InvoiceSelect($this->createStub(InvoiceRepositoryInterface::class));
        $invoice = $this->createStub(InvoiceInterface::class);
        $invoice->method('getIncrementId')->willReturn('000000042');

        $this->assertSame('text', $picker->getInputType());
        $this->assertSame('entity_id', $picker->getIdField());
        $this->assertSame('#000000042', $picker->getPreviewValue($invoice));
        $this->assertSame('', $picker->getPreviewValue(new \stdClass()));
        $this->assertSame('#%increment_id%', $picker->getPreviewTemplate());
        $this->assertSame('Loki_AdminComponents::form/field_type/entity_select.phtml', $picker->getTemplate());
    }
}
