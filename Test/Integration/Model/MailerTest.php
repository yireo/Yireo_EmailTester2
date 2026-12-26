<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Integration\Model;

use Magento\Email\Model\Template;
use Magento\Framework\DataObject;
use Magento\Framework\Event\ConfigInterface;
use Magento\Framework\Event\InvokerInterface;
use Magento\Framework\Event\Manager;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Api\Data\OrderInterfaceFactory;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yireo\EmailTester2\Model\Mailer;
use Yireo\EmailTester2\Test\Integration\Stub\RecordingTransportBuilder;

/**
 * @magentoAppArea adminhtml
 */
class MailerTest extends TestCase
{
    /**
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     * @magentoConfigFixture current_store trans_email/ident_sales/email sales@example.com
     */
    public function testConfiguredStoreIdentityIsAllowedAsSender()
    {
        $mailer = $this->createMailer('SALES@example.com');

        $this->assertNotEmpty($mailer->getHtml());
    }

    /**
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     * @magentoConfigFixture current_store emailtester2/settings/default_sender tester@example.com
     */
    public function testConfiguredDefaultSenderIsAllowedAsSender()
    {
        $mailer = $this->createMailer('tester@example.com');

        $this->assertNotEmpty($mailer->getHtml());
    }

    /**
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testUnlistedSenderIsRejected()
    {
        $mailer = $this->createMailer('ceo@attacker.example');

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('is not one of the email addresses configured for this store');
        $mailer->getHtml();
    }

    /**
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testUnknownTemplateIsRejected()
    {
        $mailer = $this->createMailer('');
        $mailer->setData('template', 'does_not_exist_template');

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Email template "does_not_exist_template" does not exist');
        $mailer->getHtml();
    }

    /**
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testUnknownNumericTemplateIsRejected()
    {
        $mailer = $this->createMailer('');
        $mailer->setData('template', '999999');

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Email template "999999" does not exist');
        $mailer->getHtml();
    }

    /**
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testUnknownStoreIsRejected()
    {
        $mailer = $this->createMailer('');
        $mailer->setData('store_id', 999999);

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Store with ID 999999 does not exist');
        $mailer->getHtml();
    }

    /**
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testHtmlContainsOrderAndSubject()
    {
        $mailer = $this->createMailer('');

        $this->assertStringContainsString('100000001', $mailer->getHtml());
        $this->assertStringContainsString('order confirmation', $mailer->getSubject());
    }

    /**
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     * @magentoConfigFixture current_store trans_email/ident_sales/email sales@example.com
     * @magentoConfigFixture default/system/smtp/disable 1
     * @magentoConfigFixture current_store system/smtp/disable 1
     */
    public function testSendUsesSenderAndRecipient()
    {
        $transportBuilder = Bootstrap::getObjectManager()->create(RecordingTransportBuilder::class);
        $mailer = $this->createMailer('sales@example.com', $transportBuilder);

        $this->assertTrue($mailer->send());
        $this->assertSame([], $mailer->getErrors());

        $message = $transportBuilder->sentMessage;
        $this->assertNotNull($message);
        $this->assertSame('sales@example.com', $message->getFrom()[0]->getEmail());
        $this->assertSame('recipient@example.com', $message->getTo()[0]->getEmail());
    }

    /**
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     * @magentoConfigFixture current_store trans_email/ident_general/email general@example.com
     * @magentoConfigFixture default/system/smtp/disable 1
     * @magentoConfigFixture current_store system/smtp/disable 1
     */
    public function testEmptySenderFallsBackToGeneralIdentity()
    {
        $transportBuilder = Bootstrap::getObjectManager()->create(RecordingTransportBuilder::class);
        $mailer = $this->createMailer('', $transportBuilder);

        $this->assertTrue($mailer->send());
        $this->assertSame('general@example.com', $transportBuilder->sentMessage->getFrom()[0]->getEmail());
    }

    /**
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testInvalidRecipientIsRejected()
    {
        $mailer = $this->createMailer('');
        $mailer->setData('email', 'not-an-email-address');

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Invalid email address "not-an-email-address"');
        $mailer->getHtml();
    }

    /**
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testDatabaseTemplateRendersNestedDirectivesWithObserverVariables(): void
    {
        $template = Bootstrap::getObjectManager()->create(Template::class);
        $template->setData([
            'template_code' => 'EmailTester2 custom order template',
            'template_text' => '{{depend formattedBillingAddress}}{{if customerEmail}}'
                . '<p>Custom order {{var order.increment_id}}: {{var observerMessage}}</p>'
                . '{{/if}}{{/depend}}',
            'template_subject' => 'Custom subject',
            'template_type' => Template::TYPE_HTML,
            'orig_template_code' => 'sales_email_order_template',
        ]);
        $template->save();

        $eventValues = [
            'email_order_set_template_vars_before' => 'order',
            'email_shipment_set_template_vars_before' => 'shipment',
            'email_creditmemo_set_template_vars_before' => 'creditmemo',
            'emailtester_variables' => 'emailtester',
        ];
        $seen = [];
        $eventManager = $this->createEventManager(
            array_keys($eventValues),
            function (Observer $observer) use ($eventValues, &$seen, $template, &$mailer): void {
                $event = $observer->getEvent();
                $name = $event->getName();
                $previous = $eventValues[end($seen)] ?? null;
                $seen[] = $name;

                if ($name === 'emailtester_variables') {
                    $payload = $event->getData();
                    $this->assertSame(['variables', 'name'], array_keys($payload));
                    $this->assertSame($previous, $payload['variables']['observerMessage']);
                    $payload['variables']['observerMessage'] = $eventValues[$name];
                    return;
                }

                $this->assertSame($mailer, $event->getSender());
                $transport = $event->getData('transportObject');
                $this->assertInstanceOf(DataObject::class, $transport);
                $variables = $transport->getData();
                if ($name === 'email_order_set_template_vars_before') {
                    $this->assertSame($transport, $event->getTransport());
                } else {
                    $this->assertSame($variables, $event->getTransport());
                }
                $this->assertSame($previous, $variables['observerMessage'] ?? null);
                $this->assertSame('100000001', $variables['order']->getIncrementId());
                $this->assertSame($variables['order'], $variables['order_data']);
                $this->assertSame($variables['customer']->getEmail(), $variables['customerEmail']);
                $this->assertNotEmpty($variables['payment_html']);
                $this->assertArrayHasKey('product', $variables);
                $this->assertArrayHasKey('invoice', $variables);
                $this->assertArrayHasKey('shipment', $variables);
                $this->assertSame((string)$template->getId(), $variables['template']);
                $this->assertSame('Custom subject', $variables['subject']);
                $transport->setData('observerMessage', $eventValues[$name]);
            }
        );
        $mailer = $this->createMailer('', eventManager: $eventManager);
        $mailer->setData('template', (string)$template->getId());

        $this->assertStringContainsString('<p>Custom order 100000001: emailtester</p>', $mailer->getHtml());
        $this->assertSame(array_keys($eventValues), $seen);
    }

    public static function alertTemplateDataProvider(): array
    {
        return [
            'stock alert' => ['catalog_productalert_email_stock_template', 'In stock alert!', 'Price change alert!'],
            'price alert' => ['catalog_productalert_email_price_template', 'Price change alert!', 'In stock alert!'],
        ];
    }

    /**
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     * @magentoAppIsolation enabled
     */
    #[DataProvider('alertTemplateDataProvider')]
    public function testDatabaseAlertTemplateRendersAlertGridOfOriginalTemplate(
        string $origTemplateCode,
        string $expectedText,
        string $unexpectedText
    ) {
        $template = Bootstrap::getObjectManager()->create(Template::class);
        $template->setData([
            'template_code' => 'EmailTester2 custom ' . $origTemplateCode,
            'template_text' => '<div>{{var alertGrid|raw}}</div>',
            'template_subject' => 'Custom alert subject',
            'template_type' => Template::TYPE_HTML,
            'orig_template_code' => $origTemplateCode,
        ]);
        $template->save();

        $mailer = $this->createMailer('');
        $mailer->setData('template', (string)$template->getId());
        $html = $mailer->getHtml();

        $this->assertStringContainsString($expectedText, $html);
        $this->assertStringNotContainsString($unexpectedText, $html);
    }

    /**
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     * @magentoComponentsDir Magento/Email/Model/_files/design
     * @magentoAppIsolation enabled
     */
    public function testThemeSpecificTemplateUsesThatTheme()
    {
        // Resolved by name, because the package name of Magento_Theme differs between Magento and Mage-OS
        Bootstrap::getObjectManager()->get('Magento\Theme\Model\Theme\Registration')->register();
        $themeText = 'customer_create_account_email_template template from Vendor/custom_theme';

        $mailer = $this->createMailer('');
        $mailer->setData('template', 'customer_create_account_email_template');
        $this->assertStringNotContainsString($themeText, $mailer->getHtml());

        $identifier = 'customer_create_account_email_template/Vendor_EmailTest/custom_theme';
        $variables = null;
        $eventManager = $this->createEventManager(
            ['emailtester_variables'],
            static function (Observer $observer) use (&$variables): void {
                $variables = $observer->getEvent()->getData('variables');
            }
        );
        $mailer = $this->createMailer('', eventManager: $eventManager);
        $mailer->setData('template', $identifier);
        $this->assertStringContainsString($themeText, $mailer->getHtml());
        $this->assertSame($identifier, $variables['template']);
        $this->assertSame($variables['customer']->getEmail(), $variables['customerEmail']);
        $this->assertNotEmpty($variables['formattedBillingAddress']);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testPaymentFailedTemplateRendersWithoutCustomer()
    {
        $mailer = $this->createMailer('');
        $mailer->setData('template', 'checkout_payment_failed_template');

        $this->assertNotEmpty($mailer->getHtml());
    }

    private function createEventManager(array $eventNames, callable $observe): Manager
    {
        $config = $this->createStub(ConfigInterface::class);
        $config->method('getObservers')->willReturnCallback(
            static fn (string $name) => in_array($name, $eventNames, true) ? [['name' => 'record_variables']] : []
        );
        $invoker = $this->createStub(InvokerInterface::class);
        $invoker->method('dispatch')->willReturnCallback(
            static function (array $configuration, Observer $observer) use ($observe): void {
                $observe($observer);
            }
        );
        return new Manager($invoker, $config);
    }

    private function createMailer(
        string $sender,
        ?RecordingTransportBuilder $transportBuilder = null,
        ?ManagerInterface $eventManager = null
    ): Mailer {
        $objectManager = Bootstrap::getObjectManager();
        $order = $objectManager->get(OrderInterfaceFactory::class)->create()->loadByIncrementId('100000001');

        $arguments = $transportBuilder ? ['transportBuilder' => $transportBuilder] : [];
        if ($eventManager !== null) {
            $arguments['eventManager'] = $eventManager;
        }
        $mailer = $objectManager->create(Mailer::class, $arguments);
        $mailer->setData([
            'template' => 'sales_email_order_template',
            'store_id' => 1,
            'order_id' => (int)$order->getEntityId(),
            'email' => 'recipient@example.com',
            'sender' => $sender,
        ]);

        return $mailer;
    }
}
