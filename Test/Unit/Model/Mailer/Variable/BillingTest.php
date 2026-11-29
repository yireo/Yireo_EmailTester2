<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Unit\Model\Mailer\Variable;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Phrase;
use Magento\Framework\PhraseFactory;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Address;
use PHPUnit\Framework\TestCase;
use Yireo\EmailTester2\Model\Mailer\Variable\Billing;

class BillingTest extends TestCase
{
    public function testGetVariableReturnsBillingAddressOfOrder(): void
    {
        $address = $this->createStub(Address::class);
        $order = $this->createStub(Order::class);
        $order->method('getBillingAddress')->willReturn($address);

        $target = new Billing($this->createPhraseFactory());
        $target->setOrder($order);

        $this->assertSame($address, $target->getVariable());
    }

    public function testGetVariableThrowsWithoutOrder(): void
    {
        $target = new Billing($this->createPhraseFactory());

        $this->expectException(NoSuchEntityException::class);
        $this->expectExceptionMessage('Could not find any order entity');
        $target->getVariable();
    }

    private function createPhraseFactory(): PhraseFactory
    {
        $phraseFactory = $this->createStub(PhraseFactory::class);
        $phraseFactory->method('create')->willReturnCallback(fn (array $data) => new Phrase($data['text']));

        return $phraseFactory;
    }
}
