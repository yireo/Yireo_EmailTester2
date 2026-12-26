<?php
/**
 * EmailTester2 plugin for Magento
 *
 * @author      Yireo (https://www.yireo.com/)
 * @copyright   Copyright 2017 Yireo (https://www.yireo.com/)
 * @license     Open Source License (OSL v3)
 */

declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Unit\Model\Mailer;

use Magento\Customer\Model\Data\CustomerSecure;
use Yireo\EmailTester2\Model\Mailer\VariableBuilder as Target;
use PHPUnit\Framework\TestCase;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Phrase;
use Yireo\EmailTester2\Model\Mailer\Variable\Comment;
use Yireo\EmailTester2\Model\Mailer\Variable\Customer;
use Yireo\EmailTester2\Model\Mailer\Variable\Invoice;
use Yireo\EmailTester2\Model\Mailer\Variable\Order;
use Yireo\EmailTester2\Model\Mailer\Variable\Store;
use Yireo\EmailTester2\Model\Mailer\VariableFactory;
use Yireo\EmailTester2\Model\Mailer\VariableInterface;
use Yireo\EmailTester2\Model\Mailer\VariableMethodFactory;
use Yireo\EmailTester2\Model\Mailer\VariablesInterface;

class VariableBuilderTest extends TestCase
{
    /**
     * @var Target
     */
    private $target;

    /**
     * Setup method
     */
    protected function setUp(): void
    {
        parent::setUp();

        /** @var VariableFactory $variableFactory */
        $variableFactory = $this->getVariableFactoryStub();

        /** @var VariableMethodFactory $variableMethodFactory */
        $variableMethodFactory = $this->getVariableMethodFactoryStub();

        $this->target = new Target($variableFactory, $variableMethodFactory);
    }

    /**
     * @test
     * @covers Target::getVariables
     */
    public function testGetVariables()
    {
        $this->target->setStoreId('bar');
        //$this->target->setStoreId(42);

        $this->target->setTemplate('dummy');
        $variables = $this->target->getVariables();

        $this->assertArrayHasKey('template', $variables);
        $this->assertEquals($variables['template'], 'dummy');
    }

    public function testVariablesOfEarlierModelsArePassedToLaterModels()
    {
        $order = new \stdClass();
        $orderModel = new class($order) implements VariablesInterface {
            public array $storeIds = [];

            public function __construct(private readonly object $order)
            {
            }

            public function setStoreId(int $storeId): void
            {
                $this->storeIds[] = $storeId;
            }

            public function getVariables(): array
            {
                return ['order' => $this->order, 'order_id' => 0];
            }
        };

        $customerModel = new class implements VariableInterface {
            public ?object $order = null;

            public function setOrder(object $order): void
            {
                $this->order = $order;
            }

            public function getVariable()
            {
                return 'customer-value';
            }
        };

        $target = $this->createTargetWithModels([Order::class => $orderModel, Customer::class => $customerModel]);
        $target->setData(['store_id' => 3, 'template' => 'dummy']);
        $variables = $target->getVariables();

        $this->assertSame([3], $orderModel->storeIds);
        $this->assertSame($order, $customerModel->order);
        $this->assertSame($order, $variables['order']);
        $this->assertSame('customer-value', $variables['customer']);
        $this->assertArrayNotHasKey('order_id', $variables, 'Empty variables are dropped');
        $this->assertSame('dummy', $variables['template']);
    }

    public function testSettersAreNotCalledForEmptyValues()
    {
        $storeModel = new class implements VariableInterface {
            public bool $called = false;

            public function setStoreId(int $storeId): void
            {
                $this->called = true;
            }

            public function getVariable()
            {
                return false;
            }
        };

        $target = $this->createTargetWithModels([Store::class => $storeModel]);
        $target->setData(['store_id' => 0]);
        $variables = $target->getVariables();

        $this->assertFalse($storeModel->called);
        $this->assertArrayNotHasKey('store', $variables);
    }

    public function testCustomCustomerProviderStillSuppliesItsOwnAliases(): void
    {
        $customerProvider = new class extends Customer {
            public function __construct()
            {
            }

            public function getVariable(): CustomerSecure
            {
                return new CustomerSecure(['email' => 'customer@example.com']);
            }

            public function getVariables(): array
            {
                return ['customerEmail' => 'custom-alias@example.com'];
            }
        };
        $variables = $this->createTargetWithModels([Customer::class => $customerProvider])->getVariables();

        $this->assertSame('customer@example.com', $variables['customer']->getEmail());
        $this->assertSame('custom-alias@example.com', $variables['customerEmail']);
    }

    public function testModelWithoutEntityIsSkipped()
    {
        $invoiceModel = new class implements VariablesInterface {
            public function getVariables(): array
            {
                throw new NoSuchEntityException(new Phrase('Could not find any invoice entity'));
            }
        };

        $commentModel = new class implements VariableInterface {
            public function getVariable()
            {
                return 'comment-value';
            }
        };

        $variables = $this->createTargetWithModels([Invoice::class => $invoiceModel, Comment::class => $commentModel])
            ->getVariables();

        $this->assertArrayNotHasKey('invoice', $variables);
        $this->assertSame('comment-value', $variables['comment']);
    }

    private function createTargetWithModels(array $models): Target
    {
        $variableFactory = $this->createStub(VariableFactory::class);
        $variableFactory->method('create')->willReturnCallback(
            fn (string $className) => $models[$className] ?? new class implements VariablesInterface {
                public function getVariables(): array
                {
                    return [];
                }
            }
        );

        return new Target($variableFactory, new VariableMethodFactory());
    }

    /**
     * @return \PHPUnit_Framework_MockObject_MockObject
     */
    private function getVariableFactoryStub()
    {
        $stub = $this->getMockBuilder(VariableFactory::class)
            ->disableOriginalConstructor()
            ->getMock();

        $stub->method('create')
            ->will($this->returnCallback([$this, 'getAutoStub']));

        return $stub;
    }

    /**
     * @return \PHPUnit_Framework_MockObject_MockObject
     */
    private function getVariableMethodFactoryStub()
    {
        $stub = $this->getMockBuilder(VariableMethodFactory::class)
            ->disableOriginalConstructor()
            ->getMock();

        return $stub;
    }

    /**
     * @return \PHPUnit_Framework_MockObject_MockObject
     */
    public function getAutoStub()
    {
        $args = func_get_args();
        $className = $args[0];

        $stub = $this->getMockBuilder($className)
            ->disableOriginalConstructor()
            ->getMock();

        return $stub;
    }
}
