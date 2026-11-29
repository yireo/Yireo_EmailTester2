<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Unit\Model\Mailer\Variable;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\Data\ProductSearchResultsInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Phrase;
use Magento\Framework\PhraseFactory;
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

    private function createTarget(ProductRepositoryInterface $productRepository): Product
    {
        $searchCriteriaBuilder = $this->createStub(SearchCriteriaBuilder::class);
        $searchCriteriaBuilder->method('setPageSize')->willReturnSelf();
        $searchCriteriaBuilder->method('create')->willReturn($this->createStub(SearchCriteriaInterface::class));

        $phraseFactory = $this->createStub(PhraseFactory::class);
        $phraseFactory->method('create')->willReturnCallback(fn (array $data) => new Phrase($data['text']));

        return new Product($productRepository, $searchCriteriaBuilder, $phraseFactory);
    }

    private function createRepositoryWithList(array $products): ProductRepositoryInterface
    {
        $searchResult = $this->createStub(ProductSearchResultsInterface::class);
        $searchResult->method('getItems')->willReturn($products);

        $productRepository = $this->createStub(ProductRepositoryInterface::class);
        $productRepository->method('getList')->willReturn($searchResult);

        return $productRepository;
    }

    private function createProduct(int $id): ProductInterface
    {
        $product = $this->createStub(ProductInterface::class);
        $product->method('getId')->willReturn($id);

        return $product;
    }
}
