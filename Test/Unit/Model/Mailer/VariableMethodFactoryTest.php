<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Unit\Model\Mailer;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yireo\EmailTester2\Model\Mailer\VariableMethodFactory;

class VariableMethodFactoryTest extends TestCase
{
    #[DataProvider('setterDataProvider')]
    public function testCreateReturnsSetterName(string $name, string|false $expectedMethod): void
    {
        $object = new class {
            public function setStoreId(int $storeId): void
            {
            }

            public function setTemplateCode(string $templateCode): void
            {
            }

            public function setOrder(object $order): void
            {
            }
        };

        $this->assertSame($expectedMethod, (new VariableMethodFactory())->create($name, $object));
    }

    public static function setterDataProvider(): array
    {
        return [
            'single word' => ['order', 'setOrder'],
            'snake case' => ['store_id', 'setStoreId'],
            'multiple underscores' => ['template_code', 'setTemplateCode'],
            'unknown method' => ['customer_id', false],
        ];
    }
}
