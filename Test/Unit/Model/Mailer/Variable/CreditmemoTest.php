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
use Magento\Framework\Phrase;
use Magento\Framework\PhraseFactory;
use Magento\Sales\Api\CreditmemoRepositoryInterface;
use Magento\Sales\Api\Data\CreditmemoInterface;
use Magento\Sales\Api\Data\CreditmemoSearchResultInterface;
use Magento\Sales\Api\Data\OrderInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Yireo\EmailTester2\Model\Mailer\Variable\Creditmemo;

class CreditmemoTest extends TestCase
{
    /**
     * Creditmemo repository results are keyed by entity ID, not by a zero-based index
     */
    public function testGetVariablesReturnsExistingCreditmemoKeyedByEntityId(): void
    {
        $existingCreditmemo = $this->createMock(CreditmemoInterface::class);
        $existingCreditmemo->method('getEntityId')->willReturn(42);

        $target = $this->createTarget([42 => $existingCreditmemo]);
        $variables = $target->getVariables();

        $this->assertSame($existingCreditmemo, $variables['creditmemo']);
        $this->assertSame(42, $variables['creditmemo_id']);
    }

    #[DataProvider('selectedCreditmemoCases')]
    public function testSelectedCreditmemoIsUsedOnlyWhenItBelongsToTheOrder(?int $selectedOrderId): void
    {
        $repository = $this->createMock(CreditmemoRepositoryInterface::class);
        $lookup = $repository->expects($this->once())->method('get')->with(42);
        $selected = $this->createStub(CreditmemoInterface::class);
        $selected->method('getOrderId')->willReturn($selectedOrderId ?? 0);
        $selected->method('getEntityId')->willReturn(42);

        if ($selectedOrderId === null) {
            $lookup->willThrowException(new NoSuchEntityException());
        } else {
            $lookup->willReturn($selected);
        }

        $newest = $this->createStub(CreditmemoInterface::class);
        $newest->method('getEntityId')->willReturn(43);
        $older = $this->createStub(CreditmemoInterface::class);
        $older->method('getEntityId')->willReturn(41);
        $matches = $selectedOrderId === 1;
        $target = $this->createTarget($matches ? null : [43 => $newest, 41 => $older], $repository);
        $target->setCreditmemoId(42);

        $variables = $target->getVariables();

        $this->assertSame($matches ? $selected : $newest, $variables['creditmemo']);
        $this->assertSame($variables['creditmemo'], $variables['creditmemo_data']);
        $this->assertSame($matches ? 42 : 43, $variables['creditmemo_id']);
    }

    public static function selectedCreditmemoCases(): array
    {
        return [
            'matching order' => [1],
            'other order' => [2],
            'credit memo not found' => [null],
        ];
    }

    public function testGetVariablesThrowsExceptionWithoutCreditmemos(): void
    {
        $target = $this->createTarget([]);

        $this->expectException(NoSuchEntityException::class);
        $this->expectExceptionMessage('Could not find any creditmemo entity');
        $target->getVariables();
    }

    private function createTarget(
        ?array $items,
        (CreditmemoRepositoryInterface&MockObject)|null $creditmemoRepository = null
    ): Creditmemo {
        $creditmemoRepository ??= $this->createMock(CreditmemoRepositoryInterface::class);
        $searchCriteriaBuilder = $this->createMock(SearchCriteriaBuilder::class);
        $sortOrderBuilder = $this->createMock(SortOrderBuilder::class);
        if ($items === null) {
            $creditmemoRepository->expects($this->never())->method('getList');
        } else {
            $searchResult = $this->createStub(CreditmemoSearchResultInterface::class);
            $searchResult->method('getItems')->willReturn($items);
            $criteria = $this->createMock(SearchCriteriaInterface::class);
            $criteria->expects($this->once())->method('setCurrentPage')->with(1);
            $criteria->expects($this->once())->method('setPageSize')->with(1);
            $creditmemoRepository->expects($this->once())->method('getList')->with($criteria)->willReturn($searchResult);
            $searchCriteriaBuilder->expects($this->once())->method('addFilter')->with('order_id', 1);
            $searchCriteriaBuilder->method('create')->willReturn($criteria);
            $sortOrderBuilder->expects($this->once())->method('setField')->with('created_at');
            $sortOrderBuilder->expects($this->once())->method('setDirection')->with(SortOrder::SORT_DESC);
            $sortOrder = new SortOrder();
            $sortOrderBuilder->method('create')->willReturn($sortOrder);
            $searchCriteriaBuilder->expects($this->once())->method('addSortOrder')->with($sortOrder);
        }

        $phraseFactory = $this->createMock(PhraseFactory::class);
        $phraseFactory->method('create')->willReturn(new Phrase('Could not find any creditmemo entity'));

        $order = $this->createMock(OrderInterface::class);
        $order->method('getEntityId')->willReturn(1);

        $searchCriteriaBuilderFactory = $this->createStub(SearchCriteriaBuilderFactory::class);
        $searchCriteriaBuilderFactory->method('create')->willReturn($searchCriteriaBuilder);

        $target = new Creditmemo(
            $creditmemoRepository,
            $searchCriteriaBuilderFactory,
            $sortOrderBuilder,
            $phraseFactory
        );
        $target->setOrder($order);

        return $target;
    }
}
