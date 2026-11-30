<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Integration\Console\Command;

use Magento\Framework\Console\CommandListInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\EmailTester2\Console\Command\ListCommand;

class ListCommandTest extends TestCase
{
    public function testCommandListsBuiltInTemplates(): void
    {
        $commands = Bootstrap::getObjectManager()->get(CommandListInterface::class)->getCommands();
        $this->assertArrayHasKey('emailtester2_list', $commands);
        $this->assertInstanceOf(ListCommand::class, $commands['emailtester2_list']);

        $commandTester = new CommandTester($commands['emailtester2_list']);

        $this->assertSame(Command::SUCCESS, $commandTester->execute([]));
        $this->assertStringContainsString('sales_email_order_template', $commandTester->getDisplay());
    }
}
