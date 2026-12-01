<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Integration\Model;

use Magento\Catalog\Test\Fixture\Product;
use Magento\Checkout\Test\Fixture\PlaceOrder;
use Magento\Checkout\Test\Fixture\SetBillingAddress;
use Magento\Checkout\Test\Fixture\SetDeliveryMethod;
use Magento\Checkout\Test\Fixture\SetGuestEmail;
use Magento\Checkout\Test\Fixture\SetPaymentMethod;
use Magento\Checkout\Test\Fixture\SetShippingAddress;
use Magento\Quote\Test\Fixture\AddProductToCart;
use Magento\Quote\Test\Fixture\GuestCart;
use Magento\Sales\Api\ShipmentRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Shipment\TrackFactory;
use Magento\Sales\Model\Order\ShipmentFactory;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yireo\EmailTester2\Model\Mailer;
use Yireo\EmailTester2\Model\Mailer\VariableBuilder;

#[AppArea('frontend')]
#[DbIsolation(true)]
#[DataFixture(Product::class, as: 'product')]
#[DataFixture(GuestCart::class, as: 'cart')]
#[DataFixture(AddProductToCart::class, ['cart_id' => '$cart.id$', 'product_id' => '$product.id$', 'qty' => 2])]
#[DataFixture(SetBillingAddress::class, ['cart_id' => '$cart.id$'])]
#[DataFixture(SetShippingAddress::class, ['cart_id' => '$cart.id$'])]
#[DataFixture(SetGuestEmail::class, ['cart_id' => '$cart.id$'])]
#[DataFixture(SetDeliveryMethod::class, ['cart_id' => '$cart.id$'])]
#[DataFixture(SetPaymentMethod::class, ['cart_id' => '$cart.id$'])]
#[DataFixture(PlaceOrder::class, ['cart_id' => '$cart.id$'], 'order')]
#[DataFixture(GuestCart::class, as: 'other_cart')]
#[DataFixture(AddProductToCart::class, ['cart_id' => '$other_cart.id$', 'product_id' => '$product.id$', 'qty' => 1])]
#[DataFixture(SetBillingAddress::class, ['cart_id' => '$other_cart.id$'])]
#[DataFixture(SetShippingAddress::class, ['cart_id' => '$other_cart.id$'])]
#[DataFixture(SetGuestEmail::class, ['cart_id' => '$other_cart.id$'])]
#[DataFixture(SetDeliveryMethod::class, ['cart_id' => '$other_cart.id$'])]
#[DataFixture(SetPaymentMethod::class, ['cart_id' => '$other_cart.id$'])]
#[DataFixture(PlaceOrder::class, ['cart_id' => '$other_cart.id$'], 'other_order')]
class ShipmentEmailTest extends TestCase
{
    private const TEMPLATE = 'sales_email_shipment_template';
    private const TRACK_NUMBER = 'TRACK-EMAILTESTER-123';

    public function testShipmentEmailRendersTrackingNumberOfOlderTrackedShipmentWithoutAnExplicitShipment(): void
    {
        $order = DataFixtureStorageManager::getStorage()->get('order');
        $this->createShipment($order, '2025-01-01 10:00:00', self::TRACK_NUMBER);
        $this->createShipment($order, '2025-01-01 11:00:00');

        $mailer = Bootstrap::getObjectManager()->create(Mailer::class);
        $mailer->setData([
            'template' => self::TEMPLATE,
            'store_id' => (int)$order->getStoreId(),
            'order_id' => (int)$order->getId(),
            'email' => 'recipient@example.com',
        ]);

        $this->assertStringContainsString(self::TRACK_NUMBER, $mailer->getHtml());
    }

    public static function explicitShipmentSelections(): array
    {
        return [
            'untracked shipment of the selected order' => ['newest_shipment', 'newest_shipment'],
            'shipment belonging to another order' => ['other_shipment', 'tracked_shipment'],
        ];
    }

    #[DataProvider('explicitShipmentSelections')]
    public function testExplicitShipmentMustBelongToTheSelectedOrder(string $selected, string $expected): void
    {
        $fixtures = DataFixtureStorageManager::getStorage();
        $order = $fixtures->get('order');
        $shipmentIds = [
            'tracked_shipment' => $this->createShipment($order, '2025-01-01 10:00:00', self::TRACK_NUMBER),
            'newest_shipment' => $this->createShipment($order, '2025-01-01 11:00:00'),
            'other_shipment' => $this->createShipment($fixtures->get('other_order'), '2025-01-01 12:00:00'),
        ];

        $builder = Bootstrap::getObjectManager()->create(VariableBuilder::class);
        $builder->setData([
            'template' => self::TEMPLATE,
            'template_code' => self::TEMPLATE,
            'store_id' => (int)$order->getStoreId(),
            'order_id' => (int)$order->getId(),
            'shipment_id' => $shipmentIds[$selected],
        ]);

        $variables = $builder->getVariables();

        $this->assertSame($shipmentIds[$expected], (int)$variables['shipment_id']);
    }

    private function createShipment(Order $order, string $createdAt, ?string $trackingNumber = null): int
    {
        $objectManager = Bootstrap::getObjectManager();
        $orderItem = $order->getAllVisibleItems()[0];
        $shipment = $objectManager->get(ShipmentFactory::class)->create($order, [$orderItem->getItemId() => 1]);
        $shipment->setCreatedAt($createdAt);

        if ($trackingNumber !== null) {
            $track = $objectManager->get(TrackFactory::class)->create();
            $track->setCarrierCode('custom')->setTitle('Test Carrier')->setTrackNumber($trackingNumber);
            $shipment->addTrack($track);
        }

        $shipment->register();

        return (int)$objectManager->get(ShipmentRepositoryInterface::class)->save($shipment)->getEntityId();
    }
}
