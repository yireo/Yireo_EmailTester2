<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Form\Field\FieldType;

use Loki\AdminComponents\Form\Field\Field;
use Loki\AdminComponents\Form\Field\FieldType\EntitySelectInterface;
use Loki\AdminComponents\Form\Field\FieldType\FieldTypeAbstract;
use Magento\Sales\Api\Data\InvoiceInterface;
use Magento\Sales\Api\InvoiceRepositoryInterface;

class InvoiceSelect extends FieldTypeAbstract implements EntitySelectInterface
{
    public function __construct(
        private readonly InvoiceRepositoryInterface $invoiceRepository,
    ) {
    }

    public function getInputType(): string
    {
        return 'text';
    }

    public function prepareField(Field $field): Field
    {
        $field->setProvider($this->invoiceRepository);
        $field->setButtonLabel('Select invoice');
        $field->setNamespace('sales_order_invoice_grid');
        if (empty($field->getData('acl_resource'))) {
            $field->setData('acl_resource', 'Magento_Sales::sales_invoice');
        }

        if (empty($field->getData('sort_field'))) {
            $field->setData('sort_field', 'created_at');
            $field->setData('sort_direction', 'DESC');
        }

        if (empty($field->getData('entity_type'))) {
            $field->setData('entity_type', 'invoice');
        }

        return $field;
    }

    public function getIdField(): string
    {
        return 'entity_id';
    }

    public function getPreviewValue($item): string
    {
        if (false === $item instanceof InvoiceInterface) {
            return '';
        }

        return '#' . $item->getIncrementId();
    }

    public function getPreviewTemplate(): string
    {
        return '#%increment_id%';
    }

    public function getTemplate(): string
    {
        return 'Loki_AdminComponents::form/field_type/entity_select.phtml';
    }
}
