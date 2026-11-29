<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Unit\Model\Mailer\Variable;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Api\StoreRepositoryInterface;
use PHPUnit\Framework\TestCase;
use Yireo\EmailTester2\Model\Mailer\Variable\Store;

class StoreTest extends TestCase
{
    public function testGetVariableReturnsStoreOfGivenId(): void
    {
        $store = $this->createStub(StoreInterface::class);
        $storeRepository = $this->createMock(StoreRepositoryInterface::class);
        $storeRepository->expects($this->once())->method('getById')->with(2)->willReturn($store);

        $target = new Store($storeRepository);
        $target->setStoreId(2);

        $this->assertSame($store, $target->getVariable());
    }

    public function testGetVariableReturnsFalseForUnknownStore(): void
    {
        $storeRepository = $this->createStub(StoreRepositoryInterface::class);
        $storeRepository->method('getById')->willThrowException(new NoSuchEntityException());

        $target = new Store($storeRepository);
        $target->setStoreId(999);

        $this->assertFalse($target->getVariable());
    }
}
