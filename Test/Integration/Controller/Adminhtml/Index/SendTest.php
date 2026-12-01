<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Integration\Controller\Adminhtml\Index;

use Magento\Backend\Model\Session as BackendSession;
use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Message\MessageInterface;
use Magento\TestFramework\TestCase\AbstractBackendController;

/**
 * @magentoAppArea adminhtml
 */
class SendTest extends AbstractBackendController
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->resource = 'Yireo_EmailTester2::send';
        $this->uri = 'backend/emailtester/index/send';
        $this->httpMethod = HttpRequest::METHOD_POST;
    }

    public function testGetRequestIsRejected()
    {
        $this->getRequest()->setMethod(HttpRequest::METHOD_GET);
        $this->dispatch($this->uri);

        $this->assertSame(404, $this->getResponse()->getHttpResponseCode());
    }

    /**
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testInvalidSenderIsRejected()
    {
        $this->getRequest()->setMethod(HttpRequest::METHOD_POST);
        $this->getRequest()->setPostValue([
            'form_key' => $this->_objectManager->get(FormKey::class)->getFormKey(),
            'template' => 'sales_email_order_template',
            'store_id' => 1,
            'mail_from' => 'not-an-email-address',
            'mail_to' => 'recipient@example.com',
        ]);

        $this->dispatch($this->uri);

        $this->assertRedirect();
        $this->assertSessionMessages(
            $this->callback(
                fn (array $messages) => str_contains(implode(' ', $messages), 'Invalid email address')
            ),
            MessageInterface::TYPE_ERROR
        );
    }

    /**
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     * @magentoConfigFixture current_store trans_email/ident_sales/email sales@example.com
     * @magentoConfigFixture default/system/smtp/disable 1
     * @magentoConfigFixture current_store system/smtp/disable 1
     */
    public function testValidRequestSendsEmailAndRemembersValues()
    {
        $backendSession = $this->_objectManager->get(BackendSession::class);
        $backendSession->unsEmailtesterValues();

        $this->dispatchSend(['mail_from' => 'sales@example.com', 'mail_to' => 'recipient@example.com']);

        $this->assertRedirect($this->stringContains('emailtester/index/index/form_id/0'));
        $this->assertSessionMessages(
            $this->containsEqual('Message sent to recipient@example.com'),
            MessageInterface::TYPE_NOTICE
        );

        $values = $backendSession->getEmailtesterValues();
        $this->assertSame('recipient@example.com', $values['mail_to']);
        $this->assertSame('sales@example.com', $values['mail_from']);
        $this->assertSame('sales_email_order_template', $values['template']);
        $this->assertArrayNotHasKey('email', $values);
        $this->assertArrayNotHasKey('sender', $values);
    }

    /**
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     * @magentoConfigFixture current_store trans_email/ident_sales/email sales@example.com
     * @magentoConfigFixture default/system/smtp/disable 1
     * @magentoConfigFixture current_store system/smtp/disable 1
     */
    public function testAdminStaysLoggedInAfterSend()
    {
        $sessionId = $this->_session->getSessionId();
        $userId = (int)$this->_auth->getUser()->getId();

        $this->dispatchSend(['mail_from' => 'sales@example.com', 'mail_to' => 'recipient@example.com']);

        $this->assertSessionMessages(
            $this->containsEqual('Message sent to recipient@example.com'),
            MessageInterface::TYPE_NOTICE
        );
        $this->assertRedirect($this->stringContains('emailtester/index/index/form_id/0'));
        $this->assertTrue($this->_auth->isLoggedIn(), 'The admin was logged out after sending an email');
        $this->assertSame($userId, (int)$this->_auth->getUser()->getId());
        $this->assertSame($sessionId, $this->_session->getSessionId());
        $this->assertSame(Area::AREA_ADMINHTML, $this->_objectManager->get(State::class)->getAreaCode());
    }

    /**
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testUnknownTemplateIsRejected()
    {
        $this->dispatchSend(['template' => 'does_not_exist_template', 'mail_to' => 'recipient@example.com']);

        $this->assertRedirect();
        $this->assertSessionMessages(
            $this->containsEqual('Email template &quot;does_not_exist_template&quot; does not exist'),
            MessageInterface::TYPE_ERROR
        );
    }

    private function dispatchSend(array $values): void
    {
        $this->getRequest()->setMethod(HttpRequest::METHOD_POST);
        $this->getRequest()->setPostValue(array_merge([
            'form_key' => $this->_objectManager->get(FormKey::class)->getFormKey(),
            'template' => 'sales_email_order_template',
            'store_id' => 1,
            'mail_from' => '',
            'mail_to' => 'recipient@example.com',
        ], $values));

        $this->dispatch($this->uri);
    }

    /**
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testUnlistedSenderIsRejected()
    {
        $this->getRequest()->setMethod(HttpRequest::METHOD_POST);
        $this->getRequest()->setPostValue([
            'form_key' => $this->_objectManager->get(FormKey::class)->getFormKey(),
            'template' => 'sales_email_order_template',
            'store_id' => 1,
            'mail_from' => 'ceo@attacker.example',
            'mail_to' => 'recipient@example.com',
        ]);

        $this->dispatch($this->uri);

        $this->assertRedirect();
        $this->assertSessionMessages(
            $this->callback(
                fn (array $messages) => str_contains(implode(' ', $messages), 'is not one of the email addresses')
            ),
            MessageInterface::TYPE_ERROR
        );
    }
}
