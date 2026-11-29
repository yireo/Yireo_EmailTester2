<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Unit\Model\Mailer;

use InvalidArgumentException;
use Magento\Framework\App\Config\ScopeConfigInterface;
use PHPUnit\Framework\TestCase;
use Yireo\EmailTester2\Model\Mailer\Addressee;
use Yireo\EmailTester2\Model\Mailer\Recipient;

class AddresseeTest extends TestCase
{
    public function testNameAndEmailFallBackToGeneralIdentity(): void
    {
        $addressee = new Addressee($this->createScopeConfig([
            'trans_email/ident_general/name' => 'Owner',
            'trans_email/ident_general/email' => 'owner@example.com',
        ]));

        $this->assertSame(['name' => 'Owner', 'email' => 'owner@example.com'], $addressee->getAsArray());
    }

    public function testExplicitNameAndEmailAreUsed(): void
    {
        $recipient = new Recipient($this->createScopeConfig([
            'trans_email/ident_general/name' => 'Owner',
            'trans_email/ident_general/email' => 'owner@example.com',
        ]));
        $recipient->setName('John Doe');
        $recipient->setEmail('john@example.com');

        $this->assertSame(['name' => 'John Doe', 'email' => 'john@example.com'], $recipient->getAsArray());
    }

    public function testNameWithEmbeddedAddressIsRejected(): void
    {
        $addressee = new Addressee($this->createScopeConfig([]));

        $this->expectException(InvalidArgumentException::class);
        $addressee->setName('John <john@example.com>');
    }

    public function testEmptyConfigReturnsEmptyString(): void
    {
        $addressee = new Addressee($this->createScopeConfig([]));

        $this->assertSame('', $addressee->getName());
        $this->assertSame('', $addressee->getEmail());
    }

    private function createScopeConfig(array $values): ScopeConfigInterface
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(fn (string $path) => $values[$path] ?? null);

        return $scopeConfig;
    }
}
