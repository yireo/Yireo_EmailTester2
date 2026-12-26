<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Integration\Controller\Adminhtml\Index;

use Magento\Backend\Model\Session as BackendSession;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Model\CustomerRegistry;
use Magento\Customer\Model\ResourceModel\Customer as CustomerResource;
use Magento\Email\Model\Template;
use Magento\Framework\Message\MessageInterface;
use Magento\Framework\View\Element\BlockFactory;
use Magento\Payment\Helper\Data as PaymentHelper;
use Magento\Sales\Api\Data\OrderInterfaceFactory;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\ObjectManager;
use Magento\TestFramework\TestCase\AbstractBackendController;
use Yireo\EmailTester2\Block\Adminhtml\Preview as PreviewBlock;
use Yireo\EmailTester2\Model\Mailer;
use Yireo\EmailTester2\Model\Mailer\Variable\Customer as CustomerVariable;
use Yireo\EmailTester2\Test\Integration\Stub\CountingTransportBuilder;
use Yireo\EmailTester2\Test\Integration\Stub\FailingPaymentHelper;
use Yireo\EmailTester2\Test\Integration\Stub\StrayPagePaymentHelper;

/**
 * @magentoAppArea adminhtml
 */
class PreviewTest extends AbstractBackendController
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->resource = 'Yireo_EmailTester2::preview';
        $this->uri = 'backend/emailtester/index/preview';
    }

    protected function tearDown(): void
    {
        /** @var ObjectManager $objectManager */
        $objectManager = Bootstrap::getObjectManager();
        $objectManager->removeSharedInstance(PaymentHelper::class);
        parent::tearDown();
    }

    /**
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testPreviewRendersOrderEmail()
    {
        $body = $this->dispatchPreview('sales_email_order_template');

        $this->assertStringContainsString('class="meta-info"', $body);
        $this->assertStringContainsString('100000001', $body);
    }

    /**
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testPreviewRendersBodyAndSubjectOnlyOnce()
    {
        $objectManager = Bootstrap::getObjectManager();
        $originalMailer = $objectManager->get(Mailer::class);
        $builder = $objectManager->create(CountingTransportBuilder::class);
        $mailer = $objectManager->create(Mailer::class, ['transportBuilder' => $builder]);
        $objectManager->addSharedInstance($mailer, Mailer::class);

        try {
            $body = $this->dispatchPreview('sales_email_order_template');

            $this->assertStringContainsString('100000001', $body);
            $this->assertStringContainsString('order confirmation', $body);
            $this->assertSame(1, $builder->renderCount);
        } finally {
            $objectManager->addSharedInstance($originalMailer, Mailer::class);
        }
    }

    /**
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testConsecutivePreviewsUseTheirOwnHtmlOrPlainTextAndSubject()
    {
        $htmlTemplateId = $this->createTemplate(Template::TYPE_HTML, '<p>HTML body</p>', '<b>HTML & subject</b>');
        $textTemplateId = $this->createTemplate(Template::TYPE_TEXT, "Plain body\nSecond line = café", 'Plain subject');
        $objectManager = Bootstrap::getObjectManager();
        $blockFactory = $objectManager->get(BlockFactory::class);
        $mailer = $objectManager->create(Mailer::class);

        $this->setPreviewParams($htmlTemplateId);
        $html = $blockFactory->createBlock(PreviewBlock::class, ['mailer' => $mailer])->getText();
        $this->assertStringContainsString('<p>HTML body</p>', $html);
        $this->assertStringContainsString('Subject: &lt;b&gt;HTML &amp; subject&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<b>HTML & subject</b>', $html);

        $this->setPreviewParams($textTemplateId);
        $text = $blockFactory->createBlock(PreviewBlock::class, ['mailer' => $mailer])->getText();
        $this->assertStringContainsString("Plain body\nSecond line = café", $text);
        $this->assertStringContainsString('Subject: Plain subject', $text);
        $this->assertStringNotContainsString('HTML body', $text);
        $this->assertStringNotContainsString('HTML &amp; subject', $text);
    }

    /**
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testPreviewSurvivesPaymentMethodCreatingStrayPage()
    {
        /** @var ObjectManager $objectManager */
        $objectManager = Bootstrap::getObjectManager();
        $objectManager->addSharedInstance(
            $objectManager->create(StrayPagePaymentHelper::class),
            PaymentHelper::class
        );

        $body = $this->dispatchPreview('sales_email_order_template');

        $this->assertStringContainsString(StrayPagePaymentHelper::PAYMENT_HTML, $body);
        $this->assertStringContainsString('class="meta-info"', $body);
    }

    /**
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testAnonymousRequestIsForwardedToLogin()
    {
        $this->_auth->logout();

        $this->setPreviewParams('sales_email_order_template');
        $this->dispatch($this->uri);
        $body = (string)$this->getResponse()->getBody();

        $this->assertSame('login', $this->getRequest()->getActionName());
        $this->assertStringNotContainsString('class="meta-info"', $body);
        $this->assertStringNotContainsString('100000001', $body);
    }

    /**
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testPreviewIsServedInSandbox()
    {
        $this->dispatchPreview('sales_email_order_template');

        $header = $this->getResponse()->getHeader('Content-Security-Policy');
        $this->assertNotFalse($header);
        $this->assertStringStartsWith('sandbox', $header->getFieldValue());

        $header = $this->getResponse()->getHeader('X-Content-Type-Options');
        $this->assertNotFalse($header);
        $this->assertSame('nosniff', $header->getFieldValue());

        $header = $this->getResponse()->getHeader('Referrer-Policy');
        $this->assertNotFalse($header);
        $this->assertSame('no-referrer', $header->getFieldValue());
    }

    /**
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testPreviewWithUnknownOrderDoesNotFallBackToOtherOrder()
    {
        $body = $this->dispatchPreview('sales_email_order_template', ['order_id' => 999999]);

        $this->assertStringContainsString('Order with ID 999999 does not exist', $body);
        $this->assertStringNotContainsString('100000001', $body);
    }

    /**
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testPreviewDoesNotLeakRealPasswordResetToken()
    {
        $objectManager = Bootstrap::getObjectManager();
        $customerId = (int)$objectManager->get(CustomerRepositoryInterface::class)
            ->get('customer@example.com')
            ->getId();
        $customerRegistry = $objectManager->get(CustomerRegistry::class);
        $customerModel = $customerRegistry->retrieve($customerId);
        $customerResource = $objectManager->get(CustomerResource::class);
        $customerResource->changeResetPasswordLinkToken($customerModel, 'real-secret-reset-token');
        $customerResource->save($customerModel);
        $customerRegistry->remove($customerId);

        $body = $this->dispatchPreview('customer_password_forgot_email_template');

        $this->assertStringNotContainsString('real-secret-reset-token', $body);
        $this->assertStringContainsString(CustomerVariable::DUMMY_RP_TOKEN, $body);
    }

    /**
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testPreviewDoesNotWriteFormValuesToSession()
    {
        $backendSession = Bootstrap::getObjectManager()->get(BackendSession::class);
        $backendSession->unsEmailtesterValues();

        $this->dispatchPreview('sales_email_order_template', ['mail_to' => 'attacker@example.com']);

        $this->assertEmpty($backendSession->getEmailtesterValues());
    }

    /**
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testUnknownTemplateDoesNotLeakExceptionDetails()
    {
        $body = $this->dispatchPreview('does_not_exist_template');

        $this->assertSame(200, $this->getResponse()->getHttpResponseCode());
        $this->assertStringContainsString('Email template &quot;does_not_exist_template&quot; does not exist', $body);
        $this->assertStringNotContainsString('Exception', $body);
        $this->assertStringNotContainsString('#0 ', $body);
    }

    /**
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testPreviewIsNotFramedByOtherSites()
    {
        $this->dispatchPreview('sales_email_order_template');

        $header = $this->getResponse()->getHeader('X-Frame-Options');
        $this->assertNotFalse($header);
        $this->assertSame('SAMEORIGIN', $header->getFieldValue());
    }

    /**
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testTemplateParameterIsEscapedInTitle()
    {
        $body = $this->dispatchPreview('<script>alert(1)</script>');

        $this->assertStringNotContainsString('<script>alert(1)</script>', $body);
        $this->assertStringContainsString('<title>&lt;script&gt;alert(1)&lt;/script&gt;</title>', $body);
    }

    /**
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testUnexpectedErrorShowsGenericMessage()
    {
        /** @var ObjectManager $objectManager */
        $objectManager = Bootstrap::getObjectManager();
        $objectManager->addSharedInstance(
            $objectManager->create(FailingPaymentHelper::class),
            PaymentHelper::class
        );

        $body = $this->dispatchPreview('sales_email_order_template');

        $this->assertStringContainsString('Unable to render email, see var/log/yireo_emailtester2.log for details', $body);
        $this->assertStringNotContainsString(FailingPaymentHelper::ERROR_MESSAGE, $body);
    }

    /**
     * The preview only renders the email body, so the sender is deliberately not validated
     *
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testPreviewDoesNotValidateSender()
    {
        $body = $this->dispatchPreview('sales_email_order_template', ['mail_from' => 'ceo@attacker.example']);

        $this->assertStringContainsString('class="meta-info"', $body);
        $this->assertStringNotContainsString('is not one of the email addresses', $body);
    }

    public function testPreviewWithoutEntitiesRedirectsWithWarning()
    {
        $this->getRequest()->setParams(['template' => 'sales_email_order_template', 'store_id' => 1]);
        $this->dispatch($this->uri);

        $this->assertRedirect($this->stringContains('emailtester/index/index'));
        $this->assertSessionMessages(
            $this->containsEqual('You have not added the required customers, products or orders yet'),
            MessageInterface::TYPE_WARNING
        );
    }

    private function createTemplate(int $type, string $body, string $subject): string
    {
        $template = Bootstrap::getObjectManager()->create(Template::class);
        $template->setData([
            'template_code' => 'EmailTester2 preview template ' . $type,
            'template_text' => $body,
            'template_subject' => $subject,
            'template_type' => $type,
            'orig_template_code' => 'sales_email_order_template',
        ]);
        $template->save();

        return (string)$template->getId();
    }

    private function dispatchPreview(string $templateId, array $overrides = []): string
    {
        $this->setPreviewParams($templateId, $overrides);
        $this->dispatch($this->uri);

        $body = (string)$this->getResponse()->getBody();
        $this->assertNotEmpty($body, 'Preview response should not be empty');

        return $body;
    }

    private function setPreviewParams(string $templateId, array $overrides = []): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $order = $objectManager->get(OrderInterfaceFactory::class)->create()->loadByIncrementId('100000001');
        $customer = $objectManager->get(CustomerRepositoryInterface::class)->get('customer@example.com');
        $product = $objectManager->get(ProductRepositoryInterface::class)->get('simple');

        $this->getRequest()->setParams([
            'template' => $templateId,
            'store_id' => 1,
            'order_id' => $order->getEntityId(),
            'customer_id' => $customer->getId(),
            'product_id' => $product->getId(),
        ]);
        $this->getRequest()->setParams(array_merge($this->getRequest()->getParams(), $overrides));
    }
}
