<?php
/**
 * EmailTester2 plugin for Magento
 *
 * @author      Yireo (https://www.yireo.com/)
 * @copyright   Copyright 2017 Yireo (https://www.yireo.com/)
 * @license     Open Source License (OSL v3)
 */

declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Unit\Model\Mailer\Variable;

use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\Api\SearchCriteriaBuilderFactory;
use Magento\Framework\Api\SortOrderBuilder;
use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\PhraseFactory;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\Data\ShipmentInterface;
use Magento\Sales\Api\Data\ShipmentItemInterfaceFactory;
use Magento\Sales\Api\Data\ShipmentSearchResultInterface;
use Magento\Sales\Api\ShipmentRepositoryInterface;
use PHPUnit\Framework\TestCase;
use Yireo\EmailTester2\Model\Mailer\Variable\Shipment;

class ShipmentTest extends TestCase
{
    /**
     * Shipment repository results are keyed by entity ID, not by a zero-based index
     */
    public function testGetVariablesReturnsExistingShipmentKeyedByEntityId()
    {
        $existingShipment = $this->createMock(ShipmentInterface::class);
        $existingShipment->method('getEntityId')->willReturn(42);

        $searchResult = $this->createMock(ShipmentSearchResultInterface::class);
        $searchResult->method('getItems')->willReturn([42 => $existingShipment]);

        $shipmentRepository = $this->createMock(ShipmentRepositoryInterface::class);
        $shipmentRepository->method('getList')->willReturn($searchResult);
        $shipmentRepository->expects($this->never())->method('create');

        $searchCriteriaBuilder = $this->createMock(SearchCriteriaBuilder::class);
        $searchCriteriaBuilder->method('addFilter')->willReturnSelf();
        $searchCriteriaBuilder->method('create')->willReturn($this->createMock(SearchCriteriaInterface::class));

        $order = $this->createMock(OrderInterface::class);
        $order->method('getEntityId')->willReturn(1);

        $target = new Shipment(
            $shipmentRepository,
            $this->createMock(ShipmentItemInterfaceFactory::class),
            $this->createSearchCriteriaBuilderFactory($searchCriteriaBuilder),
            $this->createStub(SortOrderBuilder::class),
            $this->createMock(PhraseFactory::class)
        );
        $target->setOrder($order);

        $variables = $target->getVariables();

        $this->assertSame($existingShipment, $variables['shipment']);
        $this->assertSame(42, $variables['shipment_id']);
    }

    public function testGetVariablesCreatesDummyShipmentWithoutShipments()
    {
        $searchResult = $this->createStub(ShipmentSearchResultInterface::class);
        $searchResult->method('getItems')->willReturn([]);

        $this->assertDummyShipmentIsCreated(function (ShipmentRepositoryInterface $shipmentRepository) use ($searchResult) {
            $shipmentRepository->method('getList')->willReturn($searchResult);
        });
    }

    public function testGetVariablesCreatesDummyShipmentWhenRepositoryFails()
    {
        $this->assertDummyShipmentIsCreated(function (ShipmentRepositoryInterface $shipmentRepository) {
            $shipmentRepository->method('getList')->willThrowException(new \RuntimeException('Database error'));
        });
    }

    private function assertDummyShipmentIsCreated(callable $configureRepository): void
    {
        $orderItem = $this->createStub(\Magento\Sales\Model\Order\Item::class);
        $orderItem->method('getData')->willReturn(['sku' => 'simple']);
        $orderItem->method('getId')->willReturn(5);
        $orderItem->method('getQtyOrdered')->willReturn(2.0);

        $order = $this->createStub(\Magento\Sales\Model\Order::class);
        $order->method('getEntityId')->willReturn(1);
        $order->method('getItems')->willReturn([$orderItem]);

        $shipmentItem = $this->createMock(\Magento\Sales\Model\Order\Shipment\Item::class);
        $shipmentItem->expects($this->once())->method('setData')->with(['sku' => 'simple']);
        $shipmentItem->expects($this->once())->method('setOrderItemId')->with(5);
        $shipmentItem->expects($this->once())->method('setQty')->with(2.0);

        $shipmentItemFactory = $this->createStub(ShipmentItemInterfaceFactory::class);
        $shipmentItemFactory->method('create')->willReturn($shipmentItem);

        $dummyShipment = $this->createMock(ShipmentInterface::class);
        $dummyShipment->expects($this->once())->method('setItems')->with([$shipmentItem]);
        $dummyShipment->expects($this->once())->method('setOrderId')->with(1);

        $shipmentRepository = $this->createMock(ShipmentRepositoryInterface::class);
        $shipmentRepository->expects($this->once())->method('create')->willReturn($dummyShipment);
        $configureRepository($shipmentRepository);

        $searchCriteriaBuilder = $this->createStub(SearchCriteriaBuilder::class);
        $searchCriteriaBuilder->method('addFilter')->willReturnSelf();
        $searchCriteriaBuilder->method('create')->willReturn($this->createStub(SearchCriteriaInterface::class));

        $target = new Shipment(
            $shipmentRepository,
            $shipmentItemFactory,
            $this->createSearchCriteriaBuilderFactory($searchCriteriaBuilder),
            $this->createStub(SortOrderBuilder::class),
            $this->createStub(PhraseFactory::class)
        );
        $target->setOrder($order);

        $this->assertSame($dummyShipment, $target->getVariables()['shipment']);
    }

    private function createSearchCriteriaBuilderFactory(SearchCriteriaBuilder $searchCriteriaBuilder): SearchCriteriaBuilderFactory
    {
        $searchCriteriaBuilderFactory = $this->createStub(SearchCriteriaBuilderFactory::class);
        $searchCriteriaBuilderFactory->method('create')->willReturn($searchCriteriaBuilder);

        return $searchCriteriaBuilderFactory;
    }
}
