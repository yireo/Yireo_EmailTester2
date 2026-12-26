<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Unit\Console\Command;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\EmailTester2\Console\Command\ListCommand;
use Yireo\EmailTester2\Model\Backend\Source\Email;

class ListCommandTest extends TestCase
{
    public function testCommandPrintsAllOptionsAsTable(): void
    {
        $emailOptions = $this->createStub(Email::class);
        $emailOptions->method('toOptionArray')->willReturn([
            ['value' => '', 'label' => ''],
            ['value' => '5', 'label' => 'Custom template'],
            ['value' => 'sales_email_order_template', 'label' => '[Magento_Sales] New Order'],
            ['value' => 'sales_email_order_template/Vendor/theme', 'label' => '[Magento_Sales] New Order (Vendor/theme)'],
        ]);

        $command = new ListCommand($emailOptions);
        $commandTester = new CommandTester($command);

        $this->assertSame('yireo_emailtester2:list', $command->getName());
        $this->assertSame(Command::SUCCESS, $commandTester->execute([]));

        $display = $commandTester->getDisplay();
        $this->assertMatchesRegularExpression('/Value\s+\|\s+Label/', $display);
        $this->assertMatchesRegularExpression(
            '~\| +\| +\|\R'
            . '\| 5 +\| Custom template +\|\R'
            . '\| sales_email_order_template +\| \[Magento_Sales\] New Order +\|\R'
            . '\| sales_email_order_template/Vendor/theme +\| \[Magento_Sales\] New Order \(Vendor/theme\) +\|~',
            $display
        );
    }
}
