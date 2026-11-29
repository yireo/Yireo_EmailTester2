<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Unit\Block\Adminhtml\Form;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yireo\EmailTester2\Block\Adminhtml\Form\PreviewButton;
use Yireo\EmailTester2\Block\Adminhtml\Form\SendButton;

class ButtonsTest extends TestCase
{
    public static function buttonDataProvider(): array
    {
        return [
            'preview' => [PreviewButton::class, 'Preview Email', 'emailtesterPreview'],
            'send' => [SendButton::class, 'Send Email', 'emailtesterSend'],
        ];
    }

    #[DataProvider('buttonDataProvider')]
    public function testButtonData(string $className, string $label, string $event): void
    {
        $data = (new $className())->getButtonData();

        $this->assertSame($label, (string)$data['label']);
        $this->assertSame($event, $data['id']);
        $this->assertSame($event, $data['data_attribute']['mage-init']['button']['event']);
        $this->assertSame('save primary', $data['class']);
    }
}
