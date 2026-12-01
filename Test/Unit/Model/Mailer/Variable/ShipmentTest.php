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
use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Api\SortOrder;
use Magento\Framework\Api\SortOrderBuilder;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\PhraseFactory;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\Data\ShipmentInterface;
use Magento\Sales\Api\Data\ShipmentItemInterfaceFactory;
use Magento\Sales\Api\Data\ShipmentSearchResultInterface;
use Magento\Sales\Api\Data\ShipmentTrackInterface;
use Magento\Sales\Api\ShipmentRepositoryInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Yireo\EmailTester2\Model\Mailer\Variable\Shipment;

class ShipmentTest extends TestCase
{
    #[DataProvider('selectedShipmentCases')]
    public function testSelectedShipmentIsUsedOnlyWhenItBelongsToTheOrder(?int $selectedOrderId): void
    {
        $repository = $this->createMock(ShipmentRepositoryInterface::class);
        $lookup = $repository->expects($this->once())->method('get')->with(42);
        $selectedShipment = $this->createShipment(42, $selectedOrderId ?? 0);

        if ($selectedOrderId === null) {
            $lookup->willThrowException(new NoSuchEntityException());
        } else {
            $lookup->willReturn($selectedShipment);
        }

        if ($selectedOrderId === 1) {
            $repository->expects($this->never())->method('getList');
            $repository->expects($this->never())->method('create');
            $target = $this->createTarget($repository);
            $expected = $selectedShipment;
        } else {
            $newest = $this->createShipment(44, 1);
            $expected = $this->createShipment(43, 1, true);
            $target = $this->createAutoPickTarget($repository, [44 => $newest, 43 => $expected]);
        }

        $target->setShipmentId(42);
        $variables = $target->getVariables();

        $this->assertSame($expected, $variables['shipment']);
        $this->assertSame($expected->getEntityId(), $variables['shipment_id']);
    }

    public static function selectedShipmentCases(): array
    {
        return [
            'matching order' => [1],
            'other order' => [2],
            'shipment not found' => [null],
        ];
    }

    #[DataProvider('automaticShipmentCases')]
    public function testAutomaticallyPicksNewestShipmentWithTracksOrNewestOverall(bool $hasTracks): void
    {
        $newest = $this->createShipment(44, 1);
        $previous = $this->createShipment(43, 1, $hasTracks);
        $oldest = $this->createShipment(42, 1, $hasTracks);
        $repository = $this->createMock(ShipmentRepositoryInterface::class);
        $repository->expects($this->never())->method('get');
        $target = $this->createAutoPickTarget($repository, [44 => $newest, 43 => $previous, 42 => $oldest]);

        $variables = $target->getVariables();

        $this->assertSame($hasTracks ? $previous : $newest, $variables['shipment']);
        $this->assertSame($hasTracks ? 43 : 44, $variables['shipment_id']);
    }

    public static function automaticShipmentCases(): array
    {
        return [
            'newest shipment with tracks' => [true],
            'no shipment has tracks' => [false],
        ];
    }

    private function createAutoPickTarget(ShipmentRepositoryInterface&MockObject $repository, array $items): Shipment
    {
        $sortOrder = new SortOrder();
        $sortOrderBuilder = $this->createMock(SortOrderBuilder::class);
        $sortOrderBuilder->expects($this->once())->method('setField')->with('created_at')->willReturnSelf();
        $sortOrderBuilder->expects($this->once())->method('setDirection')->with(SortOrder::SORT_DESC)->willReturnSelf();
        $sortOrderBuilder->method('create')->willReturn($sortOrder);

        $criteria = $this->createStub(SearchCriteriaInterface::class);
        $criteriaBuilder = $this->createMock(SearchCriteriaBuilder::class);
        $criteriaBuilder->expects($this->once())->method('addFilter')->with('order_id', 1)->willReturnSelf();
        $criteriaBuilder->expects($this->once())->method('addSortOrder')->with($sortOrder)->willReturnSelf();
        $criteriaBuilder->method('create')->willReturn($criteria);

        $searchResult = $this->createStub(ShipmentSearchResultInterface::class);
        $searchResult->method('getItems')->willReturn($items);
        $repository->expects($this->once())->method('getList')->with($criteria)->willReturn($searchResult);
        $repository->expects($this->never())->method('create');

        return $this->createTarget($repository, $criteriaBuilder, $sortOrderBuilder);
    }

    private function createTarget(
        ShipmentRepositoryInterface $repository,
        ?SearchCriteriaBuilder $criteriaBuilder = null,
        ?SortOrderBuilder $sortOrderBuilder = null
    ): Shipment {
        $criteriaBuilder ??= $this->createStub(SearchCriteriaBuilder::class);
        $order = $this->createStub(OrderInterface::class);
        $order->method('getEntityId')->willReturn(1);
        $target = new Shipment(
            $repository,
            $this->createStub(ShipmentItemInterfaceFactory::class),
            $this->createSearchCriteriaBuilderFactory($criteriaBuilder),
            $sortOrderBuilder ?? $this->createStub(SortOrderBuilder::class),
            $this->createStub(PhraseFactory::class)
        );
        $target->setOrder($order);

        return $target;
    }

    private function createShipment(int $id, int $orderId, bool $hasTracks = false): ShipmentInterface
    {
        $shipment = $this->createStub(ShipmentInterface::class);
        $shipment->method('getEntityId')->willReturn($id);
        $shipment->method('getOrderId')->willReturn($orderId);
        $shipment->method('getTracks')->willReturn($hasTracks ? [$this->createStub(ShipmentTrackInterface::class)] : []);

        return $shipment;
    }

    public function testGetVariablesCreatesDummyShipmentWithoutShipments(): void
    {
        $searchResult = $this->createStub(ShipmentSearchResultInterface::class);
        $searchResult->method('getItems')->willReturn([]);

        $this->assertDummyShipmentIsCreated(function (ShipmentRepositoryInterface&MockObject $repository) use (
            $searchResult
        ): void {
            $repository->expects($this->once())->method('getList')->willReturn($searchResult);
        });
    }

    public function testGetVariablesCreatesDummyShipmentWhenRepositoryFails(): void
    {
        $this->assertDummyShipmentIsCreated(function (ShipmentRepositoryInterface&MockObject $repository): void {
            $repository->expects($this->once())->method('getList')
                ->willThrowException(new \RuntimeException('Database error'));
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
