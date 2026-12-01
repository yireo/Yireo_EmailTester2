<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Integration\Controller\Adminhtml\Index;

use Magento\Framework\Acl\Builder as AclBuilder;
use Magento\TestFramework\TestCase\AbstractBackendController;
use Yireo\EmailTester2\Test\Integration\Behaviors\CheckDatabaseStatistics;

/**
 * @magentoAppArea adminhtml
 */
class IndexTest extends AbstractBackendController
{
    use CheckDatabaseStatistics;

    /**
     * Setup method
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->resource = 'Yireo_EmailTester2::index';
        $this->uri = 'backend/emailtester/index/index';
    }

    /**
     * Test whether the page contains valid body content
     *
     * @magentoAppArea adminhtml
     */
    public function testValidBodyContent()
    {
        $this->startDatabaseStatistics();

        $this->dispatch($this->uri);
        $body = $this->getResponse()->getBody();
        $this->assertTrue((bool)strpos($body, 'Send Email'));
        $this->assertTrue((bool)strpos($body, 'Preview Email'));
        $this->assertTrue((bool)strpos($body, 'Store View'));

        $this->analyseDatabaseStatistics(['select' => 100]);
    }

    /**
     * @magentoConfigFixture current_store emailtester2/settings/default_email form-recipient@example.com
     */
    public function testFormIsPrefilledWithItemData()
    {
        $this->dispatch($this->uri);

        $this->assertStringContainsString('form-recipient@example.com', (string)$this->getResponse()->getBody());
    }

    public function testAnonymousRequestIsForwardedToLogin()
    {
        $this->_auth->logout();

        $this->dispatch($this->uri);

        $this->assertSame('login', $this->getRequest()->getActionName());
        $this->assertStringNotContainsString('Preview Email', (string)$this->getResponse()->getBody());
    }

    /**
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testNoWarningsAndVersionWithEntities()
    {
        $this->dispatch($this->uri);
        $body = (string)$this->getResponse()->getBody();

        $this->assertMatchesRegularExpression('/Yireo EmailTester version \d+\.\d+\.\d+/', $body);
        $this->assertSessionMessages($this->isEmpty(), \Magento\Framework\Message\MessageInterface::TYPE_WARNING);
    }

    public function testPreviewButtonIsHiddenWithoutAccess()
    {
        $this->_objectManager->get(AclBuilder::class)
            ->getAcl()
            ->deny($this->_auth->getUser()->getRoles(), 'Yireo_EmailTester2::preview');

        $this->dispatch($this->uri);
        $body = (string)$this->getResponse()->getBody();

        $this->assertStringNotContainsString('Preview Email', $body);
        $this->assertStringContainsString('Send Email', $body);
    }

    public function testButtonsAreHiddenWithoutAccess()
    {
        $this->_objectManager->get(AclBuilder::class)
            ->getAcl()
            ->deny($this->_auth->getUser()->getRoles(), 'Yireo_EmailTester2::send');

        $this->dispatch($this->uri);
        $body = (string)$this->getResponse()->getBody();

        $this->assertStringNotContainsString('Send Email', $body);
        $this->assertStringContainsString('Preview Email', $body);
    }
}
