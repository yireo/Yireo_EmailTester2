<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Form;

use Loki\AdminComponents\Form\Form;
use Loki\AdminComponents\Form\FormBuilder;
use Loki\AdminComponents\Form\Item\ItemFactory;
use Loki\AdminComponents\Provider\FormProviderInterface;
use Loki\AdminComponents\Provider\ItemProviderInterface;
use Loki\AdminComponents\ViewModel\Options\StoreViewOptions;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\DataObject;
use Yireo\EmailTester2\Helper\Form as FormHelper;
use Yireo\EmailTester2\ViewModel\Options\EmailTemplateOptions;

class FormProvider implements FormProviderInterface, ItemProviderInterface
{
    public function __construct(
        private FormBuilder $formBuilder,
        private StoreViewOptions $storeViewOptions,
        private EmailTemplateOptions $emailTemplateOptions,
        private FormHelper $formHelper,
        private ItemFactory $itemFactory,
        private AuthorizationInterface $authorization,
    ) {
    }

    public function getForm(): Form
    {
        $form = $this->formBuilder->createForm('emailtester2_form');

        if ($this->authorization->isAllowed('Yireo_EmailTester2::send')) {
            $form->addButton($this->formBuilder->createButton('send', 'Send Email', primary: true));
        }

        if ($this->authorization->isAllowed('Yireo_EmailTester2::preview')) {
            $form->addButton($this->formBuilder->createButton('preview', 'Preview Email', primary: true));
        }

        return $form
            ->addFieldset(
                $this->formBuilder->createFieldset('base', 'Generic Settings')
                    ->addField(
                        $this->formBuilder->createField(
                            name: 'mail_from',
                            label: 'Mail From',
                            required: true,
                            fieldAttributes: [
                                'type' => 'email',
                            ]
                        )
                    )
                    ->addField(
                        $this->formBuilder->createField(
                            name: 'mail_to',
                            label: 'Mail To',
                            required: true,
                            fieldAttributes: [
                                'type' => 'email',
                            ]
                        )
                    )
                    ->addField(
                        $this->formBuilder->createField(
                            name: 'store_id',
                            label: 'Store View',
                            required: true,
                            fieldType: 'select',
                            options: $this->storeViewOptions
                        )
                    )
                    ->addField(
                        $this->formBuilder->createField(
                            name: 'template',
                            label: 'Email Template',
                            required: true,
                            fieldType: 'combobox',
                            options: $this->emailTemplateOptions
                        )
                    )
            )
            ->addFieldset(
                $this->formBuilder->createFieldset('customer', 'Customer Options')
                    ->addField(
                        $this->formBuilder->createField(
                            name: 'customer_id',
                            label: 'Customer (empty: customer of the order)',
                            required: false,
                            fieldType: 'customer_select',
                        )
                    )
            )
            ->addFieldset(
                $this->formBuilder->createFieldset('product', 'Product Options')
                    ->addField(
                        $this->formBuilder->createField(
                            name: 'product_id',
                            label: 'Product (empty: first product of the order)',
                            required: false,
                            fieldType: 'product_select',
                        )
                    )
            )
            ->addFieldset(
                $this->formBuilder->createFieldset('order', 'Order Options')
                    ->addField(
                        $this->formBuilder->createField(
                            name: 'order_id',
                            label: 'Order',
                            required: true,
                            fieldType: 'order_select',
                        )
                    )
            )
            ->addFieldset(
                $this->formBuilder->createFieldset('documents', 'Sales Documents (optional)')
                    ->addField(
                        $this->formBuilder->createField(
                            name: 'shipment_id',
                            label: 'Shipment',
                            required: false,
                            fieldType: 'shipment_select',
                        )
                    )
                    ->addField(
                        $this->formBuilder->createField(
                            name: 'invoice_id',
                            label: 'Invoice',
                            required: false,
                            fieldType: 'invoice_select',
                        )
                    )
                    ->addField(
                        $this->formBuilder->createField(
                            name: 'creditmemo_id',
                            label: 'Credit Memo',
                            required: false,
                            fieldType: 'creditmemo_select',
                        )
                    )
            );
    }

    public function getItem(int|string $identifier): DataObject
    {
        return $this->itemFactory->create($this->formHelper->getFormData());
    }

    public function saveItem(DataObject $item): void
    {
    }

    public function deleteItem(DataObject $item): void
    {
    }

    public function duplicateItem(DataObject $item): void
    {
    }
}
