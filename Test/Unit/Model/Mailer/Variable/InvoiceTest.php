<?php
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
use Magento\Sales\Api\Data\InvoiceInterface;
use Magento\Sales\Api\Data\InvoiceSearchResultInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\InvoiceRepositoryInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Yireo\EmailTester2\Model\Mailer\Variable\Invoice;

class InvoiceTest extends TestCase
{
    public function testGetVariablesReturnsExistingInvoiceKeyedByEntityId(): void
    {
        $invoice = $this->createStub(InvoiceInterface::class);
        $invoice->method('getEntityId')->willReturn(42);

        $variables = $this->createTarget([42 => $invoice], 7)->getVariables();

        $this->assertSame($invoice, $variables['invoice']);
        $this->assertSame($invoice, $variables['invoice_data']);
        $this->assertSame(42, $variables['invoice_id']);
    }

    #[DataProvider('selectedInvoiceCases')]
    public function testSelectedInvoiceIsUsedOnlyWhenItBelongsToTheOrder(?int $selectedOrderId): void
    {
        $repository = $this->createMock(InvoiceRepositoryInterface::class);
        $lookup = $repository->expects($this->once())->method('get')->with(42);
        $selected = $this->createStub(InvoiceInterface::class);
        $selected->method('getOrderId')->willReturn($selectedOrderId ?? 0);
        $selected->method('getEntityId')->willReturn(42);

        if ($selectedOrderId === null) {
            $lookup->willThrowException(new NoSuchEntityException());
        } else {
            $lookup->willReturn($selected);
        }

        $newest = $this->createStub(InvoiceInterface::class);
        $newest->method('getEntityId')->willReturn(43);
        $older = $this->createStub(InvoiceInterface::class);
        $older->method('getEntityId')->willReturn(41);
        $matches = $selectedOrderId === 7;
        $target = $this->createTarget($matches ? null : [43 => $newest, 41 => $older], 7, $repository);
        $target->setInvoiceId(42);

        $variables = $target->getVariables();

        $this->assertSame($matches ? $selected : $newest, $variables['invoice']);
        $this->assertSame($variables['invoice'], $variables['invoice_data']);
        $this->assertSame($matches ? 42 : 43, $variables['invoice_id']);
    }

    public static function selectedInvoiceCases(): array
    {
        return [
            'matching order' => [7],
            'other order' => [8],
            'invoice not found' => [null],
        ];
    }

    public function testGetVariablesThrowsWithoutInvoices(): void
    {
        $this->expectException(NoSuchEntityException::class);
        $this->expectExceptionMessage('Could not find any invoice entity');
        $this->createTarget([], 7)->getVariables();
    }

    public function testGetVariablesThrowsWithoutOrder(): void
    {
        $target = new Invoice(
            $this->createStub(InvoiceRepositoryInterface::class),
            $this->createStub(SearchCriteriaBuilderFactory::class),
            $this->createStub(SortOrderBuilder::class),
            $this->createPhraseFactory()
        );

        $this->expectException(NoSuchEntityException::class);
        $this->expectExceptionMessage('Could not find any order entity');
        $target->getVariables();
    }

    private function createTarget(
        ?array $items,
        int $orderId,
        (InvoiceRepositoryInterface&MockObject)|null $invoiceRepository = null
    ): Invoice {
        $invoiceRepository ??= $this->createMock(InvoiceRepositoryInterface::class);
        $searchCriteriaBuilder = $this->createMock(SearchCriteriaBuilder::class);
        $sortOrderBuilder = $this->createMock(SortOrderBuilder::class);
        if ($items === null) {
            $invoiceRepository->expects($this->never())->method('getList');
        } else {
            $searchResult = $this->createStub(InvoiceSearchResultInterface::class);
            $searchResult->method('getItems')->willReturn($items);
            $criteria = $this->createMock(SearchCriteriaInterface::class);
            $criteria->expects($this->once())->method('setCurrentPage')->with(1);
            $criteria->expects($this->once())->method('setPageSize')->with(1);
            $invoiceRepository->expects($this->once())->method('getList')->with($criteria)->willReturn($searchResult);
            $searchCriteriaBuilder->expects($this->once())->method('addFilter')->with('order_id', $orderId);
            $searchCriteriaBuilder->method('create')->willReturn($criteria);
            $sortOrderBuilder->expects($this->once())->method('setField')->with('created_at');
            $sortOrderBuilder->expects($this->once())->method('setDirection')->with(SortOrder::SORT_DESC);
            $sortOrder = new SortOrder();
            $sortOrderBuilder->method('create')->willReturn($sortOrder);
            $searchCriteriaBuilder->expects($this->once())->method('addSortOrder')->with($sortOrder);
        }

        $searchCriteriaBuilderFactory = $this->createStub(SearchCriteriaBuilderFactory::class);
        $searchCriteriaBuilderFactory->method('create')->willReturn($searchCriteriaBuilder);

        $order = $this->createStub(OrderInterface::class);
        $order->method('getEntityId')->willReturn($orderId);

        $target = new Invoice(
            $invoiceRepository,
            $searchCriteriaBuilderFactory,
            $sortOrderBuilder,
            $this->createPhraseFactory()
        );
        $target->setOrder($order);

        return $target;
    }

    private function createPhraseFactory(): PhraseFactory
    {
        $phraseFactory = $this->createStub(PhraseFactory::class);
        $phraseFactory->method('create')->willReturnCallback(fn (array $data) => new Phrase($data['text']));

        return $phraseFactory;
    }
}
