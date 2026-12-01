<?php declare(strict_types=1);

/**
 * Yireo EmailTester for Magento
 *
 * @package     Yireo_EmailTester
 * @author      Yireo (https://www.yireo.com/)
 * @copyright   Copyright 2017 Yireo (https://www.yireo.com/)
 * @license     Open Source License (OSL v3)
 */

namespace Yireo\EmailTester2\Model\Mailer\Variable;

use Exception;
use Magento\Framework\Api\SearchCriteriaBuilderFactory;
use Magento\Framework\Api\SortOrder;
use Magento\Framework\Api\SortOrderBuilder;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\PhraseFactory;
use Magento\Sales\Api\Data\InvoiceInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\InvoiceRepositoryInterface;
use Yireo\EmailTester2\Model\Mailer\VariablesInterface;

class Invoice implements VariablesInterface
{
    /**
     * @var OrderInterface
     */
    private $order;

    /**
     * @var int
     */
    private $invoiceId = 0;

    /**
     * @var InvoiceRepositoryInterface
     */
    private $invoiceRepository;

    /**
     * @var SearchCriteriaBuilderFactory
     */
    private $searchCriteriaBuilderFactory;

    /**
     * @var SortOrderBuilder
     */
    private $sortOrderBuilder;

    /**
     * @var PhraseFactory
     */
    private $phraseFactory;

    /**
     * @param InvoiceRepositoryInterface $invoiceRepository
     * @param SearchCriteriaBuilderFactory $searchCriteriaBuilderFactory
     * @param SortOrderBuilder $sortOrderBuilder
     * @param PhraseFactory $phraseFactory
     */
    public function __construct(
        InvoiceRepositoryInterface $invoiceRepository,
        SearchCriteriaBuilderFactory $searchCriteriaBuilderFactory,
        SortOrderBuilder $sortOrderBuilder,
        PhraseFactory $phraseFactory
    ) {
        $this->invoiceRepository = $invoiceRepository;
        $this->searchCriteriaBuilderFactory = $searchCriteriaBuilderFactory;
        $this->sortOrderBuilder = $sortOrderBuilder;
        $this->phraseFactory = $phraseFactory;
    }

    /**
     * @return array
     * @throws LocalizedException
     */
    public function getVariables(): array
    {
        $invoice = $this->getInvoice();

        return [
            'invoice' => $invoice,
            'invoice_data' => $invoice,
            'invoice_id' => $invoice->getEntityId(),
        ];
    }

    /**
     * @return InvoiceInterface
     * @throws NoSuchEntityException
     */
    private function getInvoice(): InvoiceInterface
    {
        if (empty($this->order)) {
            $phrase = $this->phraseFactory->create(['text' => 'Could not find any order entity']);
            throw new NoSuchEntityException($phrase);
        }

        $selectedInvoice = $this->getSelectedInvoice();
        if ($selectedInvoice instanceof InvoiceInterface) {
            return $selectedInvoice;
        }

        $searchCriteriaBuilder = $this->searchCriteriaBuilderFactory->create();
        $searchCriteriaBuilder->addFilter('order_id', $this->order->getEntityId());
        foreach (['created_at', 'entity_id'] as $field) {
            $this->sortOrderBuilder->setField($field);
            $this->sortOrderBuilder->setDirection(SortOrder::SORT_DESC);
            $searchCriteriaBuilder->addSortOrder($this->sortOrderBuilder->create());
        }

        $searchCriteria = $searchCriteriaBuilder->create();
        $searchCriteria->setCurrentPage(1);
        $searchCriteria->setPageSize(1);
        $invoices = $this->invoiceRepository->getList($searchCriteria)->getItems();

        $invoice = reset($invoices);
        if ($invoice instanceof InvoiceInterface) {
            return $invoice;
        }

        $phrase = $this->phraseFactory->create(['text' => 'Could not find any invoice entity']);
        throw new NoSuchEntityException($phrase);
    }

    /**
     * @return InvoiceInterface|null
     */
    private function getSelectedInvoice(): ?InvoiceInterface
    {
        if ($this->invoiceId < 1) {
            return null;
        }

        try {
            $invoice = $this->invoiceRepository->get($this->invoiceId);
        } catch (Exception $e) {
            return null;
        }

        if ((int)$invoice->getOrderId() !== (int)$this->order->getEntityId()) {
            return null;
        }

        return $invoice;
    }

    /**
     * @param int $invoiceId
     */
    public function setInvoiceId(int $invoiceId)
    {
        $this->invoiceId = $invoiceId;
    }

    /**
     * @param $order OrderInterface
     */
    public function setOrder(OrderInterface $order)
    {
        $this->order = $order;
    }
}
