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
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\PhraseFactory;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\Data\ShipmentInterface;
use Magento\Sales\Api\Data\ShipmentItemInterfaceFactory;
use Magento\Sales\Api\ShipmentRepositoryInterface;
use Magento\Sales\Model\ResourceModel\Order\Shipment as ShipmentResource;
use Yireo\EmailTester2\Model\Mailer\VariablesInterface;

class Shipment implements VariablesInterface
{
    /**
     * @var OrderInterface
     */
    private $order;

    /**
     * @var int
     */
    private $shipmentId = 0;

    /**
     * @var ShipmentRepositoryInterface
     */
    private $shipmentRepository;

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
     * @var ShipmentItemInterfaceFactory
     */
    private $shipmentItemFactory;

    /**
     * @param ShipmentRepositoryInterface $shipmentRepository
     * @param ShipmentResource $shipmentResource
     * @param ShipmentItemInterfaceFactory $shipmentItemFactory
     * @param SearchCriteriaBuilderFactory $searchCriteriaBuilderFactory
     * @param SortOrderBuilder $sortOrderBuilder
     * @param PhraseFactory $phraseFactory
     */
    public function __construct(
        ShipmentRepositoryInterface $shipmentRepository,
        private readonly ShipmentResource $shipmentResource,
        ShipmentItemInterfaceFactory $shipmentItemFactory,
        SearchCriteriaBuilderFactory $searchCriteriaBuilderFactory,
        SortOrderBuilder $sortOrderBuilder,
        PhraseFactory $phraseFactory
    ) {
        $this->shipmentRepository = $shipmentRepository;
        $this->shipmentItemFactory = $shipmentItemFactory;
        $this->searchCriteriaBuilderFactory = $searchCriteriaBuilderFactory;
        $this->sortOrderBuilder = $sortOrderBuilder;
        $this->phraseFactory = $phraseFactory;
    }

    /**
     * @return array
     * @throws NoSuchEntityException
     */
    public function getVariables(): array
    {
        $shipment = $this->getShipment();

        return [
            'shipment' => $shipment,
            'shipment_id' => $shipment->getEntityId(),
        ];
    }

    /**
     * @return ShipmentInterface
     * @throws NoSuchEntityException
     */
    private function getShipment(): ShipmentInterface
    {
        if (empty($this->order)) {
            $phrase = $this->phraseFactory->create(['text' => 'Could not find any order entity']);
            throw new NoSuchEntityException($phrase);
        }

        $selectedShipment = $this->getSelectedShipment();
        if ($selectedShipment instanceof ShipmentInterface) {
            return $selectedShipment;
        }

        try {
            $shipment = $this->getNewestTrackedShipment() ?? $this->getNewestShipment();
        } catch (Exception $e) {
            return $this->createDummyShipment();
        }

        return $shipment ?? $this->createDummyShipment();
    }

    /**
     * @return ShipmentInterface|null
     */
    private function getSelectedShipment(): ?ShipmentInterface
    {
        if ($this->shipmentId < 1) {
            return null;
        }

        try {
            $shipment = $this->shipmentRepository->get($this->shipmentId);
        } catch (Exception $e) {
            return null;
        }

        if ((int)$shipment->getOrderId() !== (int)$this->order->getEntityId()) {
            return null;
        }

        return $shipment;
    }

    /**
     * Find the newest shipment with at least one track belonging to this order.
     *
     * @return ShipmentInterface|null
     */
    private function getNewestTrackedShipment(): ?ShipmentInterface
    {
        $connection = $this->shipmentResource->getConnection();
        $tracks = $connection->select()
            ->from(['track' => $this->shipmentResource->getTable('sales_shipment_track')], 'parent_id')
            ->where('track.parent_id = shipment.entity_id')
            ->where('track.order_id = shipment.order_id');
        $select = $connection->select()
            ->from(['shipment' => $this->shipmentResource->getMainTable()], 'entity_id')
            ->where('shipment.order_id = ?', $this->order->getEntityId())
            ->where('EXISTS (' . $tracks . ')')
            ->order(['shipment.created_at DESC', 'shipment.entity_id DESC'])
            ->limit(1);
        $shipmentId = $connection->fetchOne($select);

        return $shipmentId === false ? null : $this->getNewestShipment((int)$shipmentId);
    }

    /**
     * Load the newest shipment for the order, optionally restricted to the tracked match.
     *
     * @param int|null $shipmentId
     * @return ShipmentInterface|null
     */
    private function getNewestShipment(?int $shipmentId = null): ?ShipmentInterface
    {
        $searchCriteriaBuilder = $this->searchCriteriaBuilderFactory->create();
        $searchCriteriaBuilder->addFilter('order_id', $this->order->getEntityId());
        if ($shipmentId !== null) {
            $searchCriteriaBuilder->addFilter('entity_id', $shipmentId);
        }

        foreach (['created_at', 'entity_id'] as $field) {
            $this->sortOrderBuilder->setField($field);
            $this->sortOrderBuilder->setDirection(SortOrder::SORT_DESC);
            $searchCriteriaBuilder->addSortOrder($this->sortOrderBuilder->create());
        }

        $searchCriteria = $searchCriteriaBuilder->create();
        $searchCriteria->setCurrentPage(1);
        $searchCriteria->setPageSize(1);
        $shipments = $this->shipmentRepository->getList($searchCriteria)->getItems();

        $shipment = reset($shipments);
        if ($shipment instanceof ShipmentInterface) {
            return $shipment;
        }

        return null;
    }

    /**
     * @return ShipmentInterface
     */
    private function createDummyShipment(): ShipmentInterface
    {
        $shipment = $this->shipmentRepository->create();
        $shipmentItems = $this->getShipmentItems($this->order);
        $shipment->setItems($shipmentItems);
        $shipment->setOrderId($this->order->getEntityId());
        return $shipment;
    }

    /**
     * @param OrderInterface $order
     * @return array
     */
    private function getShipmentItems(OrderInterface $order): array
    {
        $shipmentItems = [];
        $orderItems = $order->getItems();
        foreach ($orderItems as $orderItem) {
            $item = $this->shipmentItemFactory->create();
            $item->setData($orderItem->getData());
            $item->setOrderItemId($orderItem->getId());
            $item->setQty($orderItem->getQtyOrdered());
            $shipmentItems[] = $item;
        }

        return $shipmentItems;
    }

    /**
     * @param int $shipmentId
     */
    public function setShipmentId(int $shipmentId)
    {
        $this->shipmentId = $shipmentId;
    }

    /**
     * @param $order OrderInterface
     */
    public function setOrder(OrderInterface $order)
    {
        $this->order = $order;
    }
}
