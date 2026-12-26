<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Integration\Layout;

use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Result\PageFactory;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Yireo\EmailTester2\Form\FormProvider;

/**
 * @magentoAppArea adminhtml
 * @magentoCache layout disabled
 */
class EmailTesterFormLayoutTest extends TestCase
{
    public function testMergedAdminLayoutWiresTheEmailTesterForm(): void
    {
        $page = Bootstrap::getObjectManager()->get(PageFactory::class)->create();
        $page->addDefaultHandle();
        $page->addHandle('emailtester_index_index');
        $layout = $page->getLayout();

        $form = $layout->getBlock('emailtester.form');
        self::assertInstanceOf(Template::class, $form);
        self::assertSame('content', $layout->getParentName('emailtester.form'));
        self::assertSame('Loki_AdminComponents::form.phtml', $form->getTemplate());
        self::assertSame(FormProvider::class, $form->getData('provider'));
        self::assertSame('Yireo_EmailTester2::index', $form->getData('acl_resource'));

        $version = $layout->getBlock('version');
        self::assertInstanceOf(Template::class, $version);
        self::assertSame('content', $layout->getParentName('version'));
        self::assertSame('Yireo_EmailTester2::version.phtml', $version->getTemplate());

        $extension = $layout->getBlock('emailtester-component-extend');
        self::assertInstanceOf(Template::class, $extension);
        self::assertSame('loki.script', $layout->getParentName('emailtester-component-extend'));
        self::assertSame(
            'Yireo_EmailTester2::script/component-extend/emailtester-component-extend.phtml',
            $extension->getTemplate()
        );
    }
}
