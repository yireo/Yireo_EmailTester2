<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Integration\Model;

use Magento\Email\Model\ResourceModel\Template as TemplateResource;
use Magento\Email\Model\Template;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Mail\Template\FactoryInterface;
use Yireo\EmailTester2\Test\Integration\Stub\RecordingTransportBuilder;
use Magento\Sales\Api\Data\OrderInterfaceFactory;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yireo\EmailTester2\Model\Backend\Source\Email;
use Yireo\EmailTester2\Model\Mailer;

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

    public static function invalidTemplateIdentifiers(): array
    {
        return [
            'blank' => [''],
            'unknown theme' => ['customer_create_account_email_template/Vendor_EmailTest/unknown'],
            'inherited override' => ['customer_create_account_email_confirmation_template/Vendor_EmailTest/custom_theme'],
            'extra theme segment' => ['customer_create_account_email_template/Vendor_EmailTest/custom_theme/extra'],
            'wrong case' => ['customer_create_account_email_template/vendor_emailtest/custom_theme'],
        ];
    }

    /**
     * @magentoComponentsDir Magento/Email/Model/_files/design
     * @magentoAppIsolation enabled
     */
    #[DataProvider('invalidTemplateIdentifiers')]
    public function testInvalidTemplateIdentifierIsRejected(string $identifier): void
    {
        Bootstrap::getObjectManager()->get('Magento\Theme\Model\Theme\Registration')->register();
        $mailer = $this->createMailer('');
        $mailer->setData('template', $identifier);

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage(sprintf('Email template "%s" does not exist', $identifier));
        $mailer->getHtml();
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testPreviewDoesNotEnumerateTemplateOptions(): void
    {
        $optionSource = $this->createMock(Email::class);
        $optionSource->expects($this->never())->method('toOptionArray');
        $mailer = $this->createMailer('', arguments: ['emailTemplateOptions' => $optionSource]);

        $this->assertNotEmpty($mailer->getHtml());
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testConfiguredTemplateMetadataIsResolvedOnce(): void
    {
        $factory = Bootstrap::getObjectManager()->get(FactoryInterface::class);
        $metadataFactory = $this->createMock(FactoryInterface::class);
        $metadataFactory->expects($this->once())->method('get')->with('sales_email_order_template')
            ->willReturnCallback($factory->get(...));
        $mailer = $this->createMailer('', arguments: ['templateFactory' => $metadataFactory]);

        $this->assertNotEmpty($mailer->getHtml());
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
    public function testDatabaseTemplateIsRenderedWithVariablesOfOriginalTemplate()
    {
        $template = Bootstrap::getObjectManager()->create(Template::class);
        $template->setData([
            'template_code' => 'EmailTester2 custom order template',
            'template_text' => '<p>Custom order {{var order.increment_id}}</p>',
            'template_subject' => 'Custom subject',
            'template_type' => Template::TYPE_HTML,
            'orig_template_code' => 'sales_email_order_template',
        ]);
        $template->save();

        $resource = Bootstrap::getObjectManager()->get(TemplateResource::class);
        $metadataResource = $this->createMock(TemplateResource::class);
        $metadataResource->expects($this->once())->method('load')
            ->willReturnCallback($resource->load(...));
        $mailer = $this->createMailer('', arguments: ['templateResourceModel' => $metadataResource]);
        $mailer->setData('template', (string)$template->getId());

        $this->assertStringContainsString('<p>Custom order 100000001</p>', $mailer->getHtml());
    }

    /**
     * @magentoDbIsolation enabled
     */
    public function testDatabaseTemplateIdWithLeadingZeroIsRejected(): void
    {
        $template = Bootstrap::getObjectManager()->create(Template::class);
        $template->setData([
            'template_code' => 'EmailTester2 numeric identifier test',
            'template_text' => 'Hello',
            'template_type' => Template::TYPE_HTML,
        ]);
        $template->save();
        $identifier = '0' . $template->getId();
        $mailer = $this->createMailer('');
        $mailer->setData('template', $identifier);

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage(sprintf('Email template "%s" does not exist', $identifier));
        $mailer->getHtml();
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

        $mailer = $this->createMailer('');
        $mailer->setData('template', 'customer_create_account_email_template/Vendor_EmailTest/custom_theme');
        $this->assertStringContainsString($themeText, $mailer->getHtml());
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

    private function createMailer(
        string $sender,
        ?RecordingTransportBuilder $transportBuilder = null,
        array $arguments = []
    ): Mailer
    {
        $objectManager = Bootstrap::getObjectManager();
        $order = $objectManager->get(OrderInterfaceFactory::class)->create()->loadByIncrementId('100000001');

        if ($transportBuilder) {
            $arguments['transportBuilder'] = $transportBuilder;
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
