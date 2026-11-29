<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Unit\ViewModel;

use Magento\Catalog\Api\Data\ProductSearchResultsInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerSearchResultsInterface;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\Api\SearchCriteriaBuilderFactory;
use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Sales\Api\Data\OrderSearchResultInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yireo\EmailTester2\ViewModel\Form;

class FormTest extends TestCase
{
    public static function itemsDataProvider(): array
    {
        return [
            'with items' => [[new \stdClass()], true],
            'without items' => [[], false],
        ];
    }

    #[DataProvider('itemsDataProvider')]
    public function testEntityChecksReflectSearchResults(array $items, bool $expected): void
    {
        $customerResult = $this->createStub(CustomerSearchResultsInterface::class);
        $customerResult->method('getItems')->willReturn($items);
        $customerRepository = $this->createStub(CustomerRepositoryInterface::class);
        $customerRepository->method('getList')->willReturn($customerResult);

        $productResult = $this->createStub(ProductSearchResultsInterface::class);
        $productResult->method('getItems')->willReturn($items);
        $productRepository = $this->createStub(ProductRepositoryInterface::class);
        $productRepository->method('getList')->willReturn($productResult);

        $orderResult = $this->createStub(OrderSearchResultInterface::class);
        $orderResult->method('getItems')->willReturn($items);
        $orderRepository = $this->createStub(OrderRepositoryInterface::class);
        $orderRepository->method('getList')->willReturn($orderResult);

        $searchCriteriaBuilder = $this->createMock(SearchCriteriaBuilder::class);
        $searchCriteriaBuilder->expects($this->exactly(3))->method('setPageSize')->with(1)->willReturnSelf();
        $searchCriteriaBuilder->method('create')->willReturn($this->createStub(SearchCriteriaInterface::class));
        $searchCriteriaBuilderFactory = $this->createStub(SearchCriteriaBuilderFactory::class);
        $searchCriteriaBuilderFactory->method('create')->willReturn($searchCriteriaBuilder);

        $form = new Form($orderRepository, $productRepository, $customerRepository, $searchCriteriaBuilderFactory);

        $this->assertSame($expected, $form->hasCustomers());
        $this->assertSame($expected, $form->hasProducts());
        $this->assertSame($expected, $form->hasOrders());
    }
}
