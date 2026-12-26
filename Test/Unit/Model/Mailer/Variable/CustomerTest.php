<?php
declare(strict_types=1);

namespace Yireo\EmailTester2\Test\Unit\Model\Mailer\Variable;

use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Api\Data\CustomerSearchResultsInterface;
use Magento\Customer\Helper\View;
use Magento\Customer\Model\Data\CustomerSecure;
use Magento\Customer\Model\Data\CustomerSecureFactory;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Phrase;
use Magento\Framework\PhraseFactory;
use Magento\Framework\Reflection\DataObjectProcessor;
use Magento\Sales\Api\Data\OrderInterface;
use PHPUnit\Framework\TestCase;
use Yireo\EmailTester2\Model\Mailer\Variable\Customer;
use Yireo\EmailTester2\Model\Mailer\VariableBuilder;
use Yireo\EmailTester2\Model\Mailer\VariableFactory;
use Yireo\EmailTester2\Model\Mailer\VariableMethodFactory;
use Yireo\EmailTester2\Model\Mailer\VariablesInterface;

class CustomerTest extends TestCase
{
    public function testVariableBuilderResolvesCustomerOncePerBuild(): void
    {
        $customerRepository = $this->createMock(CustomerRepositoryInterface::class);
        $customerRepository->expects($this->exactly(2))->method('getById')->willReturnCallback(
            fn (int $id) => $this->createCustomer($id, "customer$id@example.com")
        );
        $variableFactory = $this->createStub(VariableFactory::class);
        $variableFactory->method('create')->willReturnCallback(
            fn (string $class) => $class === Customer::class
                ? $this->createTarget($customerRepository)
                : new class implements VariablesInterface {
                    public function getVariables(): array
                    {
                        return [];
                    }
                }
        );
        $builder = new VariableBuilder($variableFactory, new VariableMethodFactory());

        foreach ([7, 8] as $id) {
            $builder->setData(['customer_id' => $id, 'template' => 'dummy']);
            $variables = $builder->getVariables();

            $this->assertSame(
                ['customer', 'customerFirstName', 'customerLastName', 'customerName', 'customerEmail', 'template'],
                array_keys($variables)
            );
            $this->assertSame($id, $variables['customer']->getId());
            $this->assertSame('John', $variables['customerFirstName']);
            $this->assertSame('Doe', $variables['customerLastName']);
            $this->assertSame('Full Name', $variables['customerName']);
            $this->assertSame("customer$id@example.com", $variables['customerEmail']);
            $this->assertSame(Customer::DUMMY_RP_TOKEN, $variables['customer']->getData('rp_token'));
            $this->assertNull($variables['customer']->getData('password_hash'));
        }
    }

    public function testGetVariableUsesCustomerOfOrderWithoutCustomerId(): void
    {
        $customerRepository = $this->createMock(CustomerRepositoryInterface::class);
        $customerRepository->expects($this->once())->method('getById')->with(7)
            ->willReturn($this->createCustomer(7, 'order@example.com'));
        $customerRepository->expects($this->never())->method('getList');

        $order = $this->createStub(OrderInterface::class);
        $order->method('getCustomerId')->willReturn(7);

        $target = $this->createTarget($customerRepository);
        $target->setOrder($order);

        $this->assertSame('order@example.com', $target->getVariable()->getData('email'));
    }

    public function testGetVariableUsesCustomerDataOfGuestOrder(): void
    {
        $customerRepository = $this->createMock(CustomerRepositoryInterface::class);
        $customerRepository->expects($this->never())->method('getById');
        $customerRepository->expects($this->never())->method('getList');

        $target = $this->createTarget($customerRepository);
        $target->setOrder($this->createGuestOrder(0));

        $customer = $target->getVariable();

        $this->assertNull($customer->getData('id'));
        $this->assertSame('guest@example.com', $customer->getData('email'));
        $this->assertSame('Grace', $customer->getData('firstname'));
        $this->assertSame('Guest', $customer->getData('lastname'));
        $this->assertSame('Grace Guest', $customer->getData('name'));
        $this->assertSame(2, $customer->getData('store_id'));
        $this->assertSame(Customer::DUMMY_RP_TOKEN, $customer->getData('rp_token'));
        $this->assertNull($customer->getData('password_hash'));
        $this->assertSame([
            'customerFirstName' => 'Grace',
            'customerLastName' => 'Guest',
            'customerName' => 'Grace Guest',
            'customerEmail' => 'guest@example.com',
        ], $target->getVariables());
    }

    public function testGetVariableUsesCustomerDataOfOrderWithDeletedCustomer(): void
    {
        $customerRepository = $this->createMock(CustomerRepositoryInterface::class);
        $customerRepository->method('getById')->with(7)->willThrowException(new NoSuchEntityException());
        $customerRepository->expects($this->never())->method('getList');

        $target = $this->createTarget($customerRepository);
        $target->setOrder($this->createGuestOrder(7));

        $this->assertSame('guest@example.com', $target->getVariable()->getData('email'));
    }

    public function testGuestOrderUsesEmailAsNameWithoutCustomerName(): void
    {
        $order = $this->createStub(OrderInterface::class);
        $order->method('getCustomerEmail')->willReturn('nameless@example.com');

        $target = $this->createTarget($this->createRepositoryWithList([]));
        $target->setOrder($order);

        $this->assertSame('nameless@example.com', $target->getVariable()->getData('name'));
    }

    public function testCustomerIdTakesPrecedenceOverGuestOrder(): void
    {
        $customerRepository = $this->createMock(CustomerRepositoryInterface::class);
        $customerRepository->expects($this->once())->method('getById')->with(3)
            ->willReturn($this->createCustomer(3, 'chosen@example.com'));

        $target = $this->createTarget($customerRepository);
        $target->setOrder($this->createGuestOrder(0));
        $target->setCustomerId(3);

        $this->assertSame('chosen@example.com', $target->getVariable()->getData('email'));
    }

    public function testGetVariableFallsBackToFirstCustomerForOrderWithoutEmail(): void
    {
        $target = $this->createTarget($this->createRepositoryWithList([$this->createCustomer(1, 'first@example.com')]));
        $target->setOrder($this->createStub(OrderInterface::class));

        $this->assertSame('first@example.com', $target->getVariable()->getData('email'));
    }

    public function testCustomerIdTakesPrecedenceOverCustomerOfOrder(): void
    {
        $customerRepository = $this->createMock(CustomerRepositoryInterface::class);
        $customerRepository->expects($this->once())->method('getById')->with(3)
            ->willReturn($this->createCustomer(3, 'chosen@example.com'));

        $order = $this->createStub(OrderInterface::class);
        $order->method('getCustomerId')->willReturn(7);

        $target = $this->createTarget($customerRepository);
        $target->setOrder($order);
        $target->setCustomerId(3);

        $this->assertSame('chosen@example.com', $target->getVariable()->getData('email'));
    }

    public function testGetVariableRejectsUnknownCustomerId(): void
    {
        $customerRepository = $this->createMock(CustomerRepositoryInterface::class);
        $customerRepository->method('getById')->willThrowException(new NoSuchEntityException());
        $customerRepository->expects($this->never())->method('getList');

        $target = $this->createTarget($customerRepository);
        $target->setCustomerId(999);

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Customer with ID 999 does not exist');
        $target->getVariable();
    }

    public function testGetVariableFallsBackToFirstCustomer(): void
    {
        $target = $this->createTarget($this->createRepositoryWithList([$this->createCustomer(1, 'first@example.com')]));

        $customer = $target->getVariable();

        $this->assertSame('first@example.com', $customer->getData('email'));
        $this->assertSame('Full Name', $customer->getData('name'));
        $this->assertSame(Customer::DUMMY_RP_TOKEN, $customer->getData('rp_token'));
    }

    public function testGetVariableThrowsWithoutCustomers(): void
    {
        $target = $this->createTarget($this->createRepositoryWithList([]));

        $this->expectException(NoSuchEntityException::class);
        $this->expectExceptionMessage('Could not find any customer entity');
        $target->getVariable();
    }

    public function testGetVariablesReturnsCustomerNameAndEmail(): void
    {
        $target = $this->createTarget($this->createRepositoryWithList([$this->createCustomer(1, 'first@example.com')]));

        $this->assertSame([
            'customerFirstName' => 'John',
            'customerLastName' => 'Doe',
            'customerName' => 'Full Name',
            'customerEmail' => 'first@example.com',
        ], $target->getVariables());
    }

    private function createTarget(CustomerRepositoryInterface $customerRepository): Customer
    {
        $searchCriteriaBuilder = $this->createStub(SearchCriteriaBuilder::class);
        $searchCriteriaBuilder->method('create')->willReturn($this->createStub(SearchCriteriaInterface::class));

        $customerSecureFactory = $this->createStub(CustomerSecureFactory::class);
        $customerSecureFactory->method('create')->willReturnCallback(fn () => new CustomerSecure());

        $dataObjectProcessor = $this->createStub(DataObjectProcessor::class);
        $dataObjectProcessor->method('buildOutputDataArray')->willReturnCallback(
            fn (CustomerInterface $customer) => [
                'id' => $customer->getId(),
                'email' => $customer->getEmail(),
                'firstname' => 'John',
                'lastname' => 'Doe',
                'password_hash' => 'secret-hash',
                'rp_token' => 'secret-token',
            ]
        );

        $customerViewHelper = $this->createStub(View::class);
        $customerViewHelper->method('getCustomerName')->willReturn('Full Name');

        $phraseFactory = $this->createStub(PhraseFactory::class);
        $phraseFactory->method('create')->willReturnCallback(fn (array $data) => new Phrase($data['text']));

        return new Customer(
            $customerRepository,
            $searchCriteriaBuilder,
            $customerSecureFactory,
            $dataObjectProcessor,
            $customerViewHelper,
            $phraseFactory
        );
    }

    private function createGuestOrder(int $customerId): OrderInterface
    {
        $order = $this->createStub(OrderInterface::class);
        $order->method('getCustomerId')->willReturn($customerId);
        $order->method('getCustomerEmail')->willReturn('guest@example.com');
        $order->method('getCustomerFirstname')->willReturn('Grace');
        $order->method('getCustomerLastname')->willReturn('Guest');
        $order->method('getStoreId')->willReturn(2);

        return $order;
    }

    private function createRepositoryWithList(array $customers): CustomerRepositoryInterface
    {
        $searchResult = $this->createStub(CustomerSearchResultsInterface::class);
        $searchResult->method('getItems')->willReturn($customers);

        $customerRepository = $this->createStub(CustomerRepositoryInterface::class);
        $customerRepository->method('getList')->willReturn($searchResult);

        return $customerRepository;
    }

    private function createCustomer(int $id, string $email): CustomerInterface
    {
        $customer = $this->createStub(CustomerInterface::class);
        $customer->method('getId')->willReturn($id);
        $customer->method('getEmail')->willReturn($email);

        return $customer;
    }
}
