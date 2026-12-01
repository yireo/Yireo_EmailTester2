<?php

declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Unit\Form\Field\FieldType;

use Loki\AdminComponents\Form\Field\Field;
use Magento\Sales\Api\CreditmemoRepositoryInterface;
use Magento\Sales\Api\Data\CreditmemoInterface;
use PHPUnit\Framework\TestCase;
use Yireo\EmailTester2\Form\Field\FieldType\CreditmemoSelect;

final class CreditmemoSelectTest extends TestCase
{
    public function testPrepareFieldConfiguresCreditmemoPicker(): void
    {
        $repository = $this->createStub(CreditmemoRepositoryInterface::class);
        $picker = new CreditmemoSelect($repository);
        $field = new Field();

        $this->assertSame($field, $picker->prepareField($field));
        $this->assertSame($repository, $field->getProvider());
        $this->assertSame('sales_order_creditmemo_grid', $field->getNamespace());
        $this->assertSame('Magento_Sales::sales_creditmemo', $field->getData('acl_resource'));
        $this->assertSame('creditmemo', $field->getData('entity_type'));
        $this->assertSame('Select credit memo', $field->getButtonLabel());
        $this->assertSame('created_at', $field->getData('sort_field'));
        $this->assertSame('DESC', $field->getData('sort_direction'));
    }

    public function testCreditmemoPickerFormatsPreviewAndUsesEntitySelectTemplate(): void
    {
        $picker = new CreditmemoSelect($this->createStub(CreditmemoRepositoryInterface::class));
        $creditmemo = $this->createStub(CreditmemoInterface::class);
        $creditmemo->method('getIncrementId')->willReturn('000000042');

        $this->assertSame('text', $picker->getInputType());
        $this->assertSame('entity_id', $picker->getIdField());
        $this->assertSame('#000000042', $picker->getPreviewValue($creditmemo));
        $this->assertSame('', $picker->getPreviewValue(new \stdClass()));
        $this->assertSame('#%increment_id%', $picker->getPreviewTemplate());
        $this->assertSame('Loki_AdminComponents::form/field_type/entity_select.phtml', $picker->getTemplate());
    }
}
