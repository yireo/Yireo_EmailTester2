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
use Magento\Framework\Api\SortOrderBuilder;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\PhraseFactory;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\Data\ShipmentInterface;
use Magento\Sales\Api\Data\ShipmentItemInterfaceFactory;
use Magento\Sales\Api\Data\ShipmentSearchResultInterface;
use Magento\Sales\Api\Data\ShipmentTrackInterface;
use Magento\Sales\Api\Data\ShipmentTrackSearchResultInterface;
use Magento\Sales\Api\ShipmentRepositoryInterface;
use Magento\Sales\Api\ShipmentTrackRepositoryInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Yireo\EmailTester2\Model\Mailer\Variable\Shipment;

class ShipmentTest extends TestCase
{
    use ExpectsNewestFirstSorting;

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
            $expected = $this->createShipment(43, 1);
            $target = $this->createAutoPickTarget($repository, [43 => $expected], [43], [43]);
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
    public function testAutomaticallyPicksNewestTrackedShipmentOrNewestOverall(array $trackParentIds, ?array $expectedIds): void
    {
        $picked = $this->createShipment(43, 1);
        $repository = $this->createMock(ShipmentRepositoryInterface::class);
        $repository->expects($this->never())->method('get');
        $target = $this->createAutoPickTarget($repository, [43 => $picked], $trackParentIds, $expectedIds);

        $variables = $target->getVariables();

        $this->assertSame($picked, $variables['shipment']);
        $this->assertSame(43, $variables['shipment_id']);
    }

    public static function automaticShipmentCases(): array
    {
        return [
            'shipments with tracks' => [['43', '42', '43'], [43, 42]],
            'no shipment has tracks' => [[], null],
        ];
    }

    public function testFallsBackToNewestShipmentWhenTrackedShipmentsAreNotFound(): void
    {
        $newest = $this->createShipment(44, 1);
        $trackedResult = $this->createStub(ShipmentSearchResultInterface::class);
        $trackedResult->method('getItems')->willReturn([]);
        $newestResult = $this->createStub(ShipmentSearchResultInterface::class);
        $newestResult->method('getItems')->willReturn([44 => $newest]);

        $repository = $this->createMock(ShipmentRepositoryInterface::class);
        $repository->expects($this->exactly(2))->method('getList')
            ->willReturnOnConsecutiveCalls($trackedResult, $newestResult);
        $repository->expects($this->never())->method('create');

        $criteriaBuilder = $this->createStub(SearchCriteriaBuilder::class);
        $criteriaBuilder->method('create')->willReturn($this->createStub(SearchCriteriaInterface::class));

        $target = $this->createTarget(
            $repository,
            $criteriaBuilder,
            null,
            $this->createTrackRepository([43])
        );

        $this->assertSame($newest, $target->getVariables()['shipment']);
    }

    private function createAutoPickTarget(
        ShipmentRepositoryInterface&MockObject $repository,
        array $items,
        array $trackParentIds,
        ?array $expectedIds
    ): Shipment {
        $sortOrderBuilder = $this->createMock(SortOrderBuilder::class);

        $trackCriteria = $this->createStub(SearchCriteriaInterface::class);
        $trackCriteriaBuilder = $this->createMock(SearchCriteriaBuilder::class);
        $trackCriteriaBuilder->expects($this->once())->method('addFilter')->with('order_id', 1)->willReturnSelf();
        $trackCriteriaBuilder->method('create')->willReturn($trackCriteria);

        $expectedFilters = [['order_id', 1, 'eq']];
        if ($expectedIds !== null) {
            $expectedFilters[] = ['entity_id', $expectedIds, 'in'];
        }

        $filters = [];
        $criteria = $this->createMock(SearchCriteriaInterface::class);
        $criteria->expects($this->once())->method('setCurrentPage')->with(1);
        $criteria->expects($this->once())->method('setPageSize')->with(1);
        $criteriaBuilder = $this->createMock(SearchCriteriaBuilder::class);
        $criteriaBuilder->method('addFilter')
            ->willReturnCallback(function ($field, $value, $condition = 'eq') use (&$filters, $criteriaBuilder) {
                $filters[] = [$field, $value, $condition];
                return $criteriaBuilder;
            });
        $criteriaBuilder->method('create')->willReturnCallback(function () use (&$filters, $expectedFilters, $criteria) {
            $this->assertSame($expectedFilters, $filters);
            return $criteria;
        });
        $this->expectNewestFirstSorting($sortOrderBuilder, $criteriaBuilder);

        $searchResult = $this->createStub(ShipmentSearchResultInterface::class);
        $searchResult->method('getItems')->willReturn($items);
        $repository->expects($this->once())->method('getList')->with($criteria)->willReturn($searchResult);
        $repository->expects($this->never())->method('create');

        $trackRepository = $this->createTrackRepository($trackParentIds, $trackCriteria);

        $order = $this->createStub(OrderInterface::class);
        $order->method('getEntityId')->willReturn(1);
        $factory = $this->createStub(SearchCriteriaBuilderFactory::class);
        $factory->method('create')->willReturnOnConsecutiveCalls($trackCriteriaBuilder, $criteriaBuilder);

        $target = new Shipment(
            $repository,
            $trackRepository,
            $this->createStub(ShipmentItemInterfaceFactory::class),
            $factory,
            $sortOrderBuilder,
            $this->createStub(PhraseFactory::class)
        );
        $target->setOrder($order);

        return $target;
    }

    private function createTrackRepository(
        array $parentIds,
        ?SearchCriteriaInterface $expectedCriteria = null
    ): ShipmentTrackRepositoryInterface {
        $tracks = [];
        foreach ($parentIds as $parentId) {
            $track = $this->createStub(ShipmentTrackInterface::class);
            $track->method('getParentId')->willReturn($parentId);
            $tracks[] = $track;
        }

        $trackResult = $this->createStub(ShipmentTrackSearchResultInterface::class);
        $trackResult->method('getItems')->willReturn($tracks);

        $trackRepository = $this->createMock(ShipmentTrackRepositoryInterface::class);
        $getList = $trackRepository->expects($this->once())->method('getList');
        if ($expectedCriteria !== null) {
            $getList->with($expectedCriteria);
        }

        $getList->willReturn($trackResult);

        return $trackRepository;
    }

    private function createTarget(
        ShipmentRepositoryInterface $repository,
        ?SearchCriteriaBuilder $criteriaBuilder = null,
        ?SortOrderBuilder $sortOrderBuilder = null,
        ?ShipmentTrackRepositoryInterface $trackRepository = null
    ): Shipment {
        $criteriaBuilder ??= $this->createStub(SearchCriteriaBuilder::class);
        $order = $this->createStub(OrderInterface::class);
        $order->method('getEntityId')->willReturn(1);
        $target = new Shipment(
            $repository,
            $trackRepository ?? $this->createStub(ShipmentTrackRepositoryInterface::class),
            $this->createStub(ShipmentItemInterfaceFactory::class),
            $this->createSearchCriteriaBuilderFactory($criteriaBuilder),
            $sortOrderBuilder ?? $this->createStub(SortOrderBuilder::class),
            $this->createStub(PhraseFactory::class)
        );
        $target->setOrder($order);

        return $target;
    }

    private function createShipment(int $id, int $orderId): ShipmentInterface
    {
        $shipment = $this->createStub(ShipmentInterface::class);
        $shipment->method('getEntityId')->willReturn($id);
        $shipment->method('getOrderId')->willReturn($orderId);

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

    public function testGetVariablesCreatesDummyShipmentWhenTrackRepositoryFails(): void
    {
        $trackRepository = $this->createStub(ShipmentTrackRepositoryInterface::class);
        $trackRepository->method('getList')->willThrowException(new \RuntimeException('Database error'));

        $this->assertDummyShipmentIsCreated(function (ShipmentRepositoryInterface&MockObject $repository): void {
            $repository->expects($this->never())->method('getList');
        }, $trackRepository);
    }

    private function assertDummyShipmentIsCreated(
        callable $configureRepository,
        ?ShipmentTrackRepositoryInterface $trackRepository = null
    ): void {
        if ($trackRepository === null) {
            $trackResult = $this->createStub(ShipmentTrackSearchResultInterface::class);
            $trackResult->method('getItems')->willReturn([]);
            $trackRepository = $this->createStub(ShipmentTrackRepositoryInterface::class);
            $trackRepository->method('getList')->willReturn($trackResult);
        }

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
            $trackRepository,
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
