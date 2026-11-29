<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Unit\Model\Mailer\Variable;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yireo\EmailTester2\Model\Mailer\Variable\Comment;
use Yireo\EmailTester2\Model\Mailer\Variable\Reason;
use Yireo\EmailTester2\Model\Mailer\Variable\ShippingMsg;
use Yireo\EmailTester2\Model\Mailer\VariableInterface;

class StaticVariablesTest extends TestCase
{
    #[DataProvider('staticVariableDataProvider')]
    public function testGetVariableReturnsSampleText(string $className, string $expectedText): void
    {
        /** @var VariableInterface $variable */
        $variable = new $className();

        $this->assertSame($expectedText, $variable->getVariable());
    }

    public static function staticVariableDataProvider(): array
    {
        return [
            'comment' => [Comment::class, 'This is a sample comment inserted by Yireo_EmailTester.'],
            'reason' => [Reason::class, 'No real reason'],
            'shipping message' => [
                ShippingMsg::class,
                'This is a sample shipping message inserted by Yireo_EmailTester.',
            ],
        ];
    }
}
