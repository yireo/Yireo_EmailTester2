<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Unit\ViewModel;

use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Serialize\Serializer\Json;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yireo\EmailTester2\ViewModel\Version;

class VersionTest extends TestCase
{
    public function testModuleVersionIsReadFromComposerFile(): void
    {
        $this->assertSame('1.2.3', $this->createVersion(true, '{"version": "1.2.3"}')->getModuleVersion());
    }

    #[DataProvider('unknownVersionDataProvider')]
    public function testUnknownVersion(bool $exists, string $content): void
    {
        $this->assertSame('unknown', $this->createVersion($exists, $content)->getModuleVersion());
    }

    public static function unknownVersionDataProvider(): array
    {
        return [
            'missing file' => [false, ''],
            'empty file' => [true, ''],
            'empty JSON' => [true, '{}'],
            'no version' => [true, '{"name": "yireo/magento2-emailtester2"}'],
        ];
    }

    private function createVersion(bool $exists, string $content): Version
    {
        $componentRegistrar = $this->createMock(ComponentRegistrar::class);
        $componentRegistrar->method('getPath')
            ->with(ComponentRegistrar::MODULE, 'Yireo_EmailTester2')
            ->willReturn('/module');

        $file = $this->createMock(File::class);
        $file->method('isExists')->with('/module/composer.json')->willReturn($exists);
        $file->method('fileGetContents')->willReturn($content);

        return new Version($componentRegistrar, $file, new Json());
    }
}
