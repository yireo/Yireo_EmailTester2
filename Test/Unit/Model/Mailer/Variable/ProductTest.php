<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Unit\Model\Mailer\Variable;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\Data\ProductSearchResultsInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Phrase;
use Magento\Framework\PhraseFactory;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\Data\OrderItemInterface;
use PHPUnit\Framework\TestCase;
use Yireo\EmailTester2\Model\Mailer\Variable\Product;

class ProductTest extends TestCase
{
    public function testGetVariableLoadsProductByIdForStore(): void
    {
        $product = $this->createProduct(5);
        $productRepository = $this->createMock(ProductRepositoryInterface::class);
        $productRepository->expects($this->once())->method('getById')->with(5, false, 2)->willReturn($product);
        $productRepository->expects($this->never())->method('getList');

        $target = $this->createTarget($productRepository);
        $target->setProductId(5);
        $target->setStoreId(2);

        $this->assertSame($product, $target->getVariable());
    }

    public function testGetVariableRejectsUnknownProductId(): void
    {
        $productRepository = $this->createMock(ProductRepositoryInterface::class);
        $productRepository->method('getById')->willThrowException(new NoSuchEntityException());
        $productRepository->expects($this->never())->method('getList');

        $target = $this->createTarget($productRepository);
        $target->setProductId(999);

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Product with ID 999 does not exist');
        $target->getVariable();
    }

    public function testGetVariableLoadsOnlyTheFirstExistingParentProductForTheStore(): void
    {
        $product = $this->createProduct(12);
        $productRepository = $this->createMock(ProductRepositoryInterface::class);
        $productRepository->expects($this->once())->method('getById')->with(12, false, 2)->willReturn($product);
        $productRepository->expects($this->never())->method('getList');

        $collection = $this->createMock(Collection::class);
        $collection->expects($this->once())->method('setStoreId')->with(2);
        $collection->expects($this->once())->method('addIdFilter')->with([11, 10, 12, 6])->willReturnSelf();
        $collection->expects($this->once())->method('getAllIds')->willReturn(['6', '12']);

        $target = $this->createTarget($productRepository, $collection);
        $target->setStoreId(2);
        $target->setOrder($this->createOrder([
            $this->createOrderItem(11),
            $this->createOrderItem(99, 5),
            $this->createOrderItem(11),
            $this->createOrderItem(10),
            $this->createOrderItem(12),
            $this->createOrderItem(6),
        ]));

        $this->assertSame($product, $target->getVariable());
    }

    public function testProductIdTakesPrecedenceOverOrder(): void
    {
        $product = $this->createProduct(5);
        $productRepository = $this->createMock(ProductRepositoryInterface::class);
        $productRepository->expects($this->once())->method('getById')->with(5)->willReturn($product);

        $target = $this->createTarget($productRepository);
        $target->setProductId(5);
        $target->setOrder($this->createOrder([$this->createOrderItem(12)]));

        $this->assertSame($product, $target->getVariable());
    }

    public function testGetVariableFallsBackToFirstProductWithoutOrderProducts(): void
    {
        $product = $this->createProduct(1);
        $productRepository = $this->createRepositoryWithList([$product]);
        $productRepository->method('getById')->willThrowException(new NoSuchEntityException());

        $target = $this->createTarget($productRepository);
        $target->setOrder($this->createOrder([$this->createOrderItem(11)]));

        $this->assertSame($product, $target->getVariable());
    }

    public function testGetVariableFallsBackToCatalogWhenEveryCandidateWasDeleted(): void
    {
        $product = $this->createProduct(1);
        $productRepository = $this->createRepositoryWithList([$product]);
        $productRepository->method('getById')->willThrowException(new NoSuchEntityException());
        $collection = $this->createMock(Collection::class);
        $collection->expects($this->once())->method('addIdFilter')->with([11, 12])->willReturnSelf();
        $collection->expects($this->once())->method('getAllIds')->willReturn([]);

        $target = $this->createTarget($productRepository, $collection);
        $target->setOrder($this->createOrder([$this->createOrderItem(11), $this->createOrderItem(12)]));

        $this->assertSame($product, $target->getVariable());
    }

    public function testGetVariableFallsBackToFirstProduct(): void
    {
        $product = $this->createProduct(1);
        $target = $this->createTarget($this->createRepositoryWithList([$product]));

        $this->assertSame($product, $target->getVariable());
    }

    public function testGetVariableThrowsWithoutProducts(): void
    {
        $target = $this->createTarget($this->createRepositoryWithList([]));

        $this->expectException(NoSuchEntityException::class);
        $this->expectExceptionMessage('Could not find any product entity');
        $target->getVariable();
    }

    private function createTarget(ProductRepositoryInterface $productRepository, ?Collection $collection = null): Product
    {
        $searchCriteriaBuilder = $this->createStub(SearchCriteriaBuilder::class);
        $searchCriteriaBuilder->method('setPageSize')->willReturnSelf();
        $searchCriteriaBuilder->method('create')->willReturn($this->createStub(SearchCriteriaInterface::class));

        $phraseFactory = $this->createStub(PhraseFactory::class);
        $phraseFactory->method('create')->willReturnCallback(fn (array $data) => new Phrase($data['text']));

        $collectionFactory = $this->createMock(CollectionFactory::class);
        if ($collection !== null) {
            $collectionFactory->expects($this->once())->method('create')->willReturn($collection);
        } else {
            $collectionFactory->expects($this->never())->method('create');
        }

        return new Product($productRepository, $searchCriteriaBuilder, $phraseFactory, $collectionFactory);
    }

    private function createRepositoryWithList(array $products): ProductRepositoryInterface
    {
        $searchResult = $this->createStub(ProductSearchResultsInterface::class);
        $searchResult->method('getItems')->willReturn($products);

        $productRepository = $this->createStub(ProductRepositoryInterface::class);
        $productRepository->method('getList')->willReturn($searchResult);

        return $productRepository;
    }

    private function createOrder(array $items): OrderInterface
    {
        $order = $this->createStub(OrderInterface::class);
        $order->method('getItems')->willReturn($items);

        return $order;
    }

    private function createOrderItem(int $productId, ?int $parentItemId = null): OrderItemInterface
    {
        $item = $this->createStub(OrderItemInterface::class);
        $item->method('getProductId')->willReturn($productId);
        $item->method('getParentItemId')->willReturn($parentItemId);

        return $item;
    }

    private function createProduct(int $id): ProductInterface
    {
        $product = $this->createStub(ProductInterface::class);
        $product->method('getId')->willReturn($id);

        return $product;
    }
}
