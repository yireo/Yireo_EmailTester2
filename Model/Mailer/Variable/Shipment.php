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
     * @param ShipmentItemInterfaceFactory $shipmentItemFactory
     * @param SearchCriteriaBuilderFactory $searchCriteriaBuilderFactory
     * @param SortOrderBuilder $sortOrderBuilder
     * @param PhraseFactory $phraseFactory
     */
    public function __construct(
        ShipmentRepositoryInterface $shipmentRepository,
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
            $shipments = $this->getOrderShipments();
        } catch (Exception $e) {
            return $this->createDummyShipment();
        }

        foreach ($shipments as $shipment) {
            if (!empty($shipment->getTracks())) {
                return $shipment;
            }
        }

        $shipment = reset($shipments);
        if ($shipment instanceof ShipmentInterface) {
            return $shipment;
        }

        return $this->createDummyShipment();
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
     * @return ShipmentInterface[]
     */
    private function getOrderShipments(): array
    {
        $this->sortOrderBuilder->setField('created_at');
        $this->sortOrderBuilder->setDirection(SortOrder::SORT_DESC);
        $sortOrder = $this->sortOrderBuilder->create();

        $searchCriteriaBuilder = $this->searchCriteriaBuilderFactory->create();
        $searchCriteriaBuilder->addFilter('order_id', $this->order->getEntityId());
        $searchCriteriaBuilder->addSortOrder($sortOrder);
        $searchCriteria = $searchCriteriaBuilder->create();

        return $this->shipmentRepository->getList($searchCriteria)->getItems();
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
