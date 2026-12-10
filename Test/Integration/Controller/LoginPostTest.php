<?php

declare(strict_types=1);

namespace Yireo\DisableLog2\Test\Integration\Controller;

use Magento\Customer\Model\Customer as CustomerModel;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Customer\Test\Fixture\Customer;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Session\Generic as VisitorSession;
use Magento\Store\Model\ScopeInterface;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @magentoAppArea frontend
 * @magentoDbIsolation enabled
 * @magentoAppIsolation enabled
 */
final class LoginPostTest extends TestCase
{
    use DispatchPostTrait;

    private ObjectManagerInterface $objectManager;

    protected function setUp(): void
    {
        $this->objectManager = Bootstrap::getObjectManager();
    }

    #[
        Config('customer/captcha/enable', 0, ScopeInterface::SCOPE_STORE),
        DataFixture(Customer::class, as: 'customer')
    ]
    public function testLoginAndLogoutDoNotWriteLogs(): void
    {
        $customer = $this->getCustomer();
        $visitorRowsBefore = $this->countRows('customer_visitor');

        $this->login($customer);
        $this->assertTrue($this->objectManager->get(CustomerSession::class)->isLoggedIn());

        $visitorData = $this->objectManager->get(VisitorSession::class)->getVisitorData();
        $this->assertGreaterThan(0, (int)($visitorData['visitor_id'] ?? 0));
        $this->assertSame((int)$customer->getId(), (int)($visitorData['customer_id'] ?? 0));
        $this->assertSame(0, $this->countRows('customer_visitor', 'visitor_id', (int)$visitorData['visitor_id']));

        $customerSession = $this->objectManager->get(CustomerSession::class);
        $customerSession->logout();
        $this->assertFalse($customerSession->isLoggedIn());

        $this->assertSame(0, $this->countRows('customer_log', 'customer_id', (int)$customer->getId()));
        $this->assertSame($visitorRowsBefore, $this->countRows('customer_visitor'));
    }

    #[
        Config('customer/captcha/enable', 0, ScopeInterface::SCOPE_STORE),
        Config('customer/disable_log2/keep_customer_log', 1),
        Config('customer/disable_log2/keep_customer_log', 1, ScopeInterface::SCOPE_STORE),
        DataFixture(Customer::class, as: 'customer')
    ]
    public function testLoginWritesCustomerLogWhenKept(): void
    {
        $customer = $this->getCustomer();
        $visitorRowsBefore = $this->countRows('customer_visitor');

        $this->login($customer);
        $this->assertTrue($this->objectManager->get(CustomerSession::class)->isLoggedIn());

        $this->assertSame(1, $this->countRows('customer_log', 'customer_id', (int)$customer->getId()));
        $this->assertSame($visitorRowsBefore, $this->countRows('customer_visitor'));
    }

    private function login(CustomerModel $customer): void
    {
        $this->dispatchPost('customer/account/loginPost', [
            'login' => [
                'username' => $customer->getEmail(),
                'password' => 'password',
            ],
        ]);
    }

    private function getCustomer(): CustomerModel
    {
        $customer = DataFixtureStorageManager::getStorage()->get('customer');
        if (!$customer instanceof CustomerModel) {
            throw new RuntimeException('Customer fixture is not a customer model');
        }

        return $customer;
    }

    private function countRows(string $table, ?string $column = null, ?int $value = null): int
    {
        $resource = $this->objectManager->get(ResourceConnection::class);
        $connection = $resource->getConnection();
        $select = $connection->select()->from($resource->getTableName($table), ['COUNT(*)']);
        if ($column !== null) {
            $select->where($column . ' = ?', $value);
        }

        return (int)$connection->fetchOne($select);
    }
}
