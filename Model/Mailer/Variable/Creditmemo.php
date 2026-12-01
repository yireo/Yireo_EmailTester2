<?php declare(strict_types = 1);

/**
 * Yireo EmailTester for Magento
 *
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
use Magento\Sales\Api\CreditmemoRepositoryInterface;
use Magento\Sales\Api\Data\CreditmemoInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Yireo\EmailTester2\Model\Mailer\VariablesInterface;

class Creditmemo implements VariablesInterface
{
    /**
     * @var OrderInterface
     */
    private $order;

    /**
     * @var int
     */
    private $creditmemoId = 0;

    /**
     * @var CreditmemoRepositoryInterface
     */
    private $creditmemoRepository;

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
     * @param CreditmemoRepositoryInterface $creditmemoRepository
     * @param SearchCriteriaBuilderFactory $searchCriteriaBuilderFactory
     * @param SortOrderBuilder $sortOrderBuilder
     * @param PhraseFactory $phraseFactory
     */
    public function __construct(
        CreditmemoRepositoryInterface $creditmemoRepository,
        SearchCriteriaBuilderFactory $searchCriteriaBuilderFactory,
        SortOrderBuilder $sortOrderBuilder,
        PhraseFactory $phraseFactory
    ) {
        $this->creditmemoRepository = $creditmemoRepository;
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
        $creditmemo = $this->getCreditmemo();

        return [
            'creditmemo' => $creditmemo,
            'creditmemo_data' => $creditmemo,
            'creditmemo_id' => $creditmemo->getEntityId(),
        ];
    }

    /**
     * @return CreditmemoInterface
     * @throws NoSuchEntityException
     */
    private function getCreditmemo(): CreditmemoInterface
    {
        if (empty($this->order)) {
            $phrase = $this->phraseFactory->create(['text' => 'Could not find any order entity']);
            throw new NoSuchEntityException($phrase);
        }

        $selectedCreditmemo = $this->getSelectedCreditmemo();
        if ($selectedCreditmemo instanceof CreditmemoInterface) {
            return $selectedCreditmemo;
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
        $searchResult = $this->creditmemoRepository->getList($searchCriteria);
        $creditmemos = $searchResult->getItems();

        $creditmemo = reset($creditmemos);
        if ($creditmemo instanceof CreditmemoInterface) {
            return $creditmemo;
        }

        $phrase = $this->phraseFactory->create(['text' => 'Could not find any creditmemo entity']);
        throw new NoSuchEntityException($phrase);
    }

    /**
     * @return CreditmemoInterface|null
     */
    private function getSelectedCreditmemo(): ?CreditmemoInterface
    {
        if ($this->creditmemoId < 1) {
            return null;
        }

        try {
            $creditmemo = $this->creditmemoRepository->get($this->creditmemoId);
        } catch (Exception $e) {
            return null;
        }

        if ((int)$creditmemo->getOrderId() !== (int)$this->order->getEntityId()) {
            return null;
        }

        return $creditmemo;
    }

    /**
     * @param int $creditmemoId
     */
    public function setCreditmemoId(int $creditmemoId)
    {
        $this->creditmemoId = $creditmemoId;
    }

    /**
     * @param $order OrderInterface
     */
    public function setOrder(OrderInterface $order)
    {
        $this->order = $order;
    }
}
