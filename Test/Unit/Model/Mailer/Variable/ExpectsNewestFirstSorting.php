<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Unit\Model\Mailer\Variable;

use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\Api\SortOrder;
use Magento\Framework\Api\SortOrderBuilder;
use PHPUnit\Framework\MockObject\MockObject;

trait ExpectsNewestFirstSorting
{
    private function expectNewestFirstSorting(
        SortOrderBuilder&MockObject $sortOrderBuilder,
        SearchCriteriaBuilder&MockObject $searchCriteriaBuilder
    ): void {
        $data = [];
        $sortOrderBuilder->expects($this->exactly(2))->method('setField')
            ->willReturnCallback(function (string $field) use (&$data, $sortOrderBuilder) {
                $data[SortOrder::FIELD] = $field;
                return $sortOrderBuilder;
            });
        $sortOrderBuilder->expects($this->exactly(2))->method('setDirection')
            ->willReturnCallback(function (string $direction) use (&$data, $sortOrderBuilder) {
                $data[SortOrder::DIRECTION] = $direction;
                return $sortOrderBuilder;
            });
        $sortOrderBuilder->method('create')->willReturnCallback(function () use (&$data) {
            return new SortOrder($data);
        });

        $expected = [['created_at', SortOrder::SORT_DESC], ['entity_id', SortOrder::SORT_DESC]];
        $index = 0;
        $searchCriteriaBuilder->expects($this->exactly(2))->method('addSortOrder')
            ->willReturnCallback(function (SortOrder $sortOrder) use (&$index, $expected, $searchCriteriaBuilder) {
                $this->assertSame($expected[$index++], [$sortOrder->getField(), $sortOrder->getDirection()]);
                return $searchCriteriaBuilder;
            });
    }
}
