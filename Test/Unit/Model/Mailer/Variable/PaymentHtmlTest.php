<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Unit\Model\Mailer\Variable;

use Exception;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Phrase;
use Magento\Framework\PhraseFactory;
use Magento\Payment\Helper\Data as PaymentHelper;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Payment;
use PHPUnit\Framework\TestCase;
use Yireo\EmailTester2\Model\Mailer\Variable\PaymentHtml;

class PaymentHtmlTest extends TestCase
{
    public function testGetVariableReturnsPaymentInfoBlockForStore(): void
    {
        $payment = $this->createStub(Payment::class);
        $order = $this->createStub(Order::class);
        $order->method('getPayment')->willReturn($payment);

        $paymentHelper = $this->createMock(PaymentHelper::class);
        $paymentHelper->expects($this->once())
            ->method('getInfoBlockHtml')
            ->with($payment, 3)
            ->willReturn('<p>Check / Money order</p>');

        $target = new PaymentHtml($paymentHelper, $this->createPhraseFactory());
        $target->setOrder($order);
        $target->setStoreId(3);

        $this->assertSame('<p>Check / Money order</p>', $target->getVariable());
    }

    public function testGetVariableReturnsFallbackWhenPaymentHelperFails(): void
    {
        $order = $this->createStub(Order::class);
        $order->method('getPayment')->willReturn($this->createStub(Payment::class));

        $paymentHelper = $this->createStub(PaymentHelper::class);
        $paymentHelper->method('getInfoBlockHtml')->willThrowException(new Exception('Unknown payment method'));

        $target = new PaymentHtml($paymentHelper, $this->createPhraseFactory());
        $target->setOrder($order);

        $this->assertSame('No payment available', $target->getVariable());
    }

    public function testGetVariableThrowsWithoutOrder(): void
    {
        $target = new PaymentHtml($this->createStub(PaymentHelper::class), $this->createPhraseFactory());

        $this->expectException(NoSuchEntityException::class);
        $target->getVariable();
    }

    private function createPhraseFactory(): PhraseFactory
    {
        $phraseFactory = $this->createStub(PhraseFactory::class);
        $phraseFactory->method('create')->willReturnCallback(fn (array $data) => new Phrase($data['text']));

        return $phraseFactory;
    }
}
