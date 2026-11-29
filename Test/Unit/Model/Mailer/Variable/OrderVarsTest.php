<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Unit\Model\Mailer\Variable;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Phrase;
use Magento\Framework\PhraseFactory;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Address;
use Magento\Sales\Model\Order\Address\Renderer;
use PHPUnit\Framework\TestCase;
use Yireo\EmailTester2\Model\Mailer\Variable\OrderVars;

class OrderVarsTest extends TestCase
{
    public function testGetVariablesFormatsBothAddresses(): void
    {
        $billing = $this->createStub(Address::class);
        $shipping = $this->createStub(Address::class);

        $variables = $this->getVariables($this->createOrder($billing, $shipping, false), [
            [$billing, 'billing-html'],
            [$shipping, 'shipping-html'],
        ]);

        $this->assertSame('shipping-html', $variables['formattedShippingAddress']);
        $this->assertSame('billing-html', $variables['formattedBillingAddress']);
        $this->assertSame('created-at', $variables['created_at_formatted']);
    }

    public function testShippingAddressFallsBackToBillingAddress(): void
    {
        $billing = $this->createStub(Address::class);

        $variables = $this->getVariables($this->createOrder($billing, null, false), [[$billing, 'billing-html']]);

        $this->assertSame('billing-html', $variables['formattedShippingAddress']);
    }

    public function testVirtualOrderHasNoShippingAddress(): void
    {
        $billing = $this->createStub(Address::class);
        $shipping = $this->createStub(Address::class);

        $variables = $this->getVariables($this->createOrder($billing, $shipping, true), [
            [$billing, 'billing-html'],
            [$shipping, 'shipping-html'],
        ]);

        $this->assertSame('', $variables['formattedShippingAddress']);
        $this->assertSame('billing-html', $variables['formattedBillingAddress']);
    }

    public function testOrderWithoutAddressesReturnsEmptyStrings(): void
    {
        $variables = $this->getVariables($this->createOrder(null, null, false), []);

        $this->assertSame('', $variables['formattedShippingAddress']);
        $this->assertSame('', $variables['formattedBillingAddress']);
    }

    public function testGetVariablesThrowsWithoutOrder(): void
    {
        $phraseFactory = $this->createStub(PhraseFactory::class);
        $phraseFactory->method('create')->willReturnCallback(fn (array $data) => new Phrase($data['text']));

        $this->expectException(NoSuchEntityException::class);
        (new OrderVars($this->createStub(Renderer::class), $phraseFactory))->getVariables();
    }

    private function getVariables(Order $order, array $formatMap): array
    {
        $renderer = $this->createStub(Renderer::class);
        $renderer->method('format')->willReturnCallback(function (Address $address, string $type) use ($formatMap) {
            $this->assertSame('html', $type);
            foreach ($formatMap as [$mappedAddress, $html]) {
                if ($mappedAddress === $address) {
                    return $html;
                }
            }

            return null;
        });

        $target = new OrderVars($renderer, $this->createStub(PhraseFactory::class));
        $target->setOrder($order);

        return $target->getVariables();
    }

    private function createOrder(?Address $billing, ?Address $shipping, bool $isVirtual): Order
    {
        $order = $this->createStub(Order::class);
        $order->method('getBillingAddress')->willReturn($billing);
        $order->method('getShippingAddress')->willReturn($shipping);
        $order->method('getIsVirtual')->willReturn($isVirtual);
        $order->method('getCreatedAtFormatted')->willReturn('created-at');

        return $order;
    }
}
