<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Unit\Config;

use Magento\Framework\App\Config\ScopeConfigInterface;
use PHPUnit\Framework\TestCase;
use Yireo\EmailTester2\Config\Config;

class ConfigTest extends TestCase
{
    public function testShortPathsArePrefixedWithModuleSection(): void
    {
        $config = $this->createConfig([
            'emailtester2/settings/default_transactional' => 'sales_email_order_template',
            'emailtester2/settings/debug' => '1',
        ]);

        $this->assertSame('sales_email_order_template', $config->getDefaultTransactional());
        $this->assertTrue($config->isDebug());
    }

    public function testIsEnabledDefaultsToFalse(): void
    {
        $this->assertFalse($this->createConfig([])->isEnabled());
    }

    public function testSenderAndEmailFallBackToGeneralIdentity(): void
    {
        $config = $this->createConfig(['trans_email/ident_general/email' => 'general@example.com']);

        $this->assertSame('general@example.com', $config->getDefaultSender());
        $this->assertSame('general@example.com', $config->getDefaultEmail());
    }

    public function testConfiguredSenderAndEmailOverrideGeneralIdentity(): void
    {
        $config = $this->createConfig([
            'trans_email/ident_general/email' => 'general@example.com',
            'emailtester2/settings/default_sender' => 'sender@example.com',
            'emailtester2/settings/default_email' => 'to@example.com',
        ]);

        $this->assertSame('sender@example.com', $config->getDefaultSender());
        $this->assertSame('to@example.com', $config->getDefaultEmail());
    }

    public function testNumericValuesAreCastToIntegers(): void
    {
        $config = $this->createConfig([
            'emailtester2/settings/default_customer' => '11',
            'emailtester2/settings/default_product' => '22',
            'emailtester2/settings/default_order' => '33',
            'emailtester2/settings/limit_customer' => '50',
            'emailtester2/settings/limit_product' => '60',
            'emailtester2/settings/limit_order' => '70',
        ]);

        $this->assertSame(11, $config->getDefaultCustomer());
        $this->assertSame(22, $config->getDefaultProduct());
        $this->assertSame(33, $config->getDefaultOrder());
        $this->assertSame(50, $config->getLimitCustomer());
        $this->assertSame(60, $config->getLimitProduct());
        $this->assertSame(70, $config->getLimitOrder());
    }

    public function testMissingValuesReturnEmptyDefaults(): void
    {
        $config = $this->createConfig([]);

        $this->assertSame('', $config->getDefaultSender());
        $this->assertSame('', $config->getDefaultTransactional());
        $this->assertSame(0, $config->getDefaultOrder());
        $this->assertSame('', $config->getCustomOrder());
        $this->assertSame('', $config->getCustomCustomer());
        $this->assertSame('', $config->getCustomProduct());
    }

    private function createConfig(array $values): Config
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(fn (string $path) => $values[$path] ?? null);

        return new Config($scopeConfig);
    }
}
