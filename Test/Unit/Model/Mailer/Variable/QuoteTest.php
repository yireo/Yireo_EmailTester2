<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Unit\Model\Mailer\Variable;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\Data\CartInterface;
use Magento\Sales\Model\Order;
use PHPUnit\Framework\TestCase;
use Yireo\EmailTester2\Model\Mailer\Variable\Quote;

class QuoteTest extends TestCase
{
    public function testGetVariableReturnsQuoteOfOrder(): void
    {
        $quote = $this->createStub(CartInterface::class);
        $quoteRepository = $this->createMock(CartRepositoryInterface::class);
        $quoteRepository->expects($this->once())->method('get')->with(42)->willReturn($quote);

        $target = new Quote($quoteRepository);
        $target->setOrder($this->createOrder(42));

        $this->assertSame($quote, $target->getVariable());
    }

    public function testGetVariableReturnsFalseWithoutOrder(): void
    {
        $this->assertFalse((new Quote($this->createStub(CartRepositoryInterface::class)))->getVariable());
    }

    public function testGetVariableReturnsFalseWithoutQuoteId(): void
    {
        $quoteRepository = $this->createMock(CartRepositoryInterface::class);
        $quoteRepository->expects($this->never())->method('get');

        $target = new Quote($quoteRepository);
        $target->setOrder($this->createOrder(null));

        $this->assertFalse($target->getVariable());
    }

    public function testGetVariableReturnsFalseForUnknownQuote(): void
    {
        $quoteRepository = $this->createStub(CartRepositoryInterface::class);
        $quoteRepository->method('get')->willThrowException(new NoSuchEntityException());

        $target = new Quote($quoteRepository);
        $target->setOrder($this->createOrder(42));

        $this->assertFalse($target->getVariable());
    }

    private function createOrder(?int $quoteId): Order
    {
        $order = $this->createStub(Order::class);
        $order->method('getQuoteId')->willReturn($quoteId);

        return $order;
    }
}
