<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Unit\Model\Mailer\Variable;

use Magento\Framework\App\Config\ScopeConfigInterface;
use PHPUnit\Framework\TestCase;
use Yireo\EmailTester2\Model\Mailer\Variable\OtherVars;

class OtherVarsTest extends TestCase
{
    public function testGetVariablesReadsStoreInformationOfGivenStore(): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            function (string $path, string $scope, int $storeId): ?string {
                $this->assertSame('store', $scope);
                $this->assertSame(2, $storeId);

                return [
                    'general/store_information/hours' => '9-17',
                    'general/store_information/phone' => '0123456789',
                ][$path] ?? null;
            }
        );

        $otherVars = new OtherVars($scopeConfig);
        $otherVars->setStoreId(2);

        $this->assertSame([
            'checkoutType' => 'Dummy Checkout',
            'store_hours' => '9-17',
            'store_phone' => '0123456789',
        ], $otherVars->getVariables());
    }

    public function testMissingStoreInformationReturnsEmptyStrings(): void
    {
        $variables = (new OtherVars($this->createStub(ScopeConfigInterface::class)))->getVariables();

        $this->assertSame('', $variables['store_hours']);
        $this->assertSame('', $variables['store_phone']);
    }
}
