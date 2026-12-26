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
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\PhraseFactory;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\Data\ShipmentInterface;
use Magento\Sales\Api\Data\ShipmentItemInterfaceFactory;
use Magento\Sales\Api\Data\ShipmentSearchResultInterface;
use Magento\Sales\Api\ShipmentRepositoryInterface;
use Magento\Sales\Model\ResourceModel\Order\Shipment as ShipmentResource;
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
            $shipmentResource = $this->createMock(ShipmentResource::class);
            $shipmentResource->expects($this->never())->method('getConnection');
            $target = $this->createTarget($repository, $shipmentResource);
            $expected = $selectedShipment;
        } else {
            $expected = $this->createShipment(43, 1);
            $target = $this->createAutoPickTarget($repository, $expected, '43');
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
    public function testAutomaticallyPicksNewestTrackedShipmentOrNewestOverall(string|false $trackedId): void
    {
        $picked = $this->createShipment(43, 1);
        $repository = $this->createMock(ShipmentRepositoryInterface::class);
        $repository->expects($this->never())->method('get');
        $target = $this->createAutoPickTarget($repository, $picked, $trackedId);

        $variables = $target->getVariables();

        $this->assertSame($picked, $variables['shipment']);
        $this->assertSame(43, $variables['shipment_id']);
    }

    public static function automaticShipmentCases(): array
    {
        return [
            'shipments with tracks' => ['43'],
            'no shipment has tracks' => [false],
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
            $this->createShipmentResource('43'),
            $criteriaBuilder
        );

        $this->assertSame($newest, $target->getVariables()['shipment']);
    }

    private function createAutoPickTarget(
        ShipmentRepositoryInterface&MockObject $repository,
        ShipmentInterface $shipment,
        string|false $trackedId
    ): Shipment {
        $sortOrderBuilder = $this->createMock(SortOrderBuilder::class);

        $expectedFilters = [['order_id', 1, 'eq']];
        if ($trackedId !== false) {
            $expectedFilters[] = ['entity_id', (int)$trackedId, 'eq'];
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
        $searchResult->method('getItems')->willReturn([$shipment->getEntityId() => $shipment]);
        $repository->expects($this->once())->method('getList')
            ->with($criteria)->willReturn($searchResult);
        $repository->expects($this->never())->method('create');

        return $this->createTarget(
            $repository,
            $this->createShipmentResource($trackedId),
            $criteriaBuilder,
            $sortOrderBuilder
        );
    }

    private function createShipmentResource(string|false $trackedId): ShipmentResource
    {
        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $select->method('order')->willReturnSelf();
        $select->method('limit')->willReturnSelf();

        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->expects($this->once())->method('fetchOne')->with($select)->willReturn($trackedId);

        $resource = $this->createStub(ShipmentResource::class);
        $resource->method('getConnection')->willReturn($connection);
        return $resource;
    }

    private function createTarget(
        ShipmentRepositoryInterface $repository,
        ShipmentResource $shipmentResource,
        ?SearchCriteriaBuilder $criteriaBuilder = null,
        ?SortOrderBuilder $sortOrderBuilder = null
    ): Shipment {
        $criteriaBuilder ??= $this->createStub(SearchCriteriaBuilder::class);
        $order = $this->createStub(OrderInterface::class);
        $order->method('getEntityId')->willReturn(1);
        $target = new Shipment(
            $repository,
            $shipmentResource,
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

    public function testGetVariablesCreatesDummyShipmentWhenTrackedLookupFails(): void
    {
        $shipmentResource = $this->createStub(ShipmentResource::class);
        $shipmentResource->method('getConnection')->willThrowException(new \RuntimeException('Database error'));

        $this->assertDummyShipmentIsCreated(function (ShipmentRepositoryInterface&MockObject $repository): void {
            $repository->expects($this->never())->method('getList');
        }, $shipmentResource);
    }

    private function assertDummyShipmentIsCreated(
        callable $configureRepository,
        ?ShipmentResource $shipmentResource = null
    ): void {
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
            $shipmentResource ?? $this->createShipmentResource(false),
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
