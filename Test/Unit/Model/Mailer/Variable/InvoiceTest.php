<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Unit\Model\Mailer\Variable;

use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\Api\SearchCriteriaBuilderFactory;
use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Api\SortOrderBuilder;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Phrase;
use Magento\Framework\PhraseFactory;
use Magento\Sales\Api\Data\InvoiceInterface;
use Magento\Sales\Api\Data\InvoiceSearchResultInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\InvoiceRepositoryInterface;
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

    private function createTarget(array $items, int $orderId): Invoice
    {
        $searchResult = $this->createStub(InvoiceSearchResultInterface::class);
        $searchResult->method('getItems')->willReturn($items);

        $invoiceRepository = $this->createStub(InvoiceRepositoryInterface::class);
        $invoiceRepository->method('getList')->willReturn($searchResult);

        $searchCriteriaBuilder = $this->createMock(SearchCriteriaBuilder::class);
        $searchCriteriaBuilder->expects($this->once())->method('addFilter')->with('order_id', $orderId)->willReturnSelf();
        $searchCriteriaBuilder->method('create')->willReturn($this->createStub(SearchCriteriaInterface::class));

        $searchCriteriaBuilderFactory = $this->createStub(SearchCriteriaBuilderFactory::class);
        $searchCriteriaBuilderFactory->method('create')->willReturn($searchCriteriaBuilder);

        $order = $this->createStub(OrderInterface::class);
        $order->method('getEntityId')->willReturn($orderId);

        $target = new Invoice(
            $invoiceRepository,
            $searchCriteriaBuilderFactory,
            $this->createStub(SortOrderBuilder::class),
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
