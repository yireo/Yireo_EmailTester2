<?php

declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Unit\Form\Field\FieldType;

use Loki\AdminComponents\Form\Field\Field;
use Magento\Sales\Api\Data\ShipmentInterface;
use Magento\Sales\Api\ShipmentRepositoryInterface;
use PHPUnit\Framework\TestCase;
use Yireo\EmailTester2\Form\Field\FieldType\ShipmentSelect;

final class ShipmentSelectTest extends TestCase
{
    public function testPrepareFieldConfiguresShipmentPicker(): void
    {
        $repository = $this->createStub(ShipmentRepositoryInterface::class);
        $picker = new ShipmentSelect($repository);
        $field = new Field();

        $this->assertSame($field, $picker->prepareField($field));
        $this->assertSame($repository, $field->getProvider());
        $this->assertSame('sales_order_shipment_grid', $field->getNamespace());
        $this->assertSame('Magento_Sales::shipment', $field->getData('acl_resource'));
        $this->assertSame('shipment', $field->getData('entity_type'));
        $this->assertSame('Select shipment', $field->getButtonLabel());
        $this->assertSame('created_at', $field->getData('sort_field'));
        $this->assertSame('DESC', $field->getData('sort_direction'));
    }

    public function testShipmentPickerFormatsPreviewAndUsesEntitySelectTemplate(): void
    {
        $picker = new ShipmentSelect($this->createStub(ShipmentRepositoryInterface::class));
        $shipment = $this->createStub(ShipmentInterface::class);
        $shipment->method('getIncrementId')->willReturn('000000042');

        $this->assertSame('text', $picker->getInputType());
        $this->assertSame('entity_id', $picker->getIdField());
        $this->assertSame('#000000042', $picker->getPreviewValue($shipment));
        $this->assertSame('', $picker->getPreviewValue(new \stdClass()));
        $this->assertSame('#%increment_id%', $picker->getPreviewTemplate());
        $this->assertSame('Loki_AdminComponents::form/field_type/entity_select.phtml', $picker->getTemplate());
    }
}
