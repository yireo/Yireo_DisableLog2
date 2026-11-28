<?php

declare(strict_types=1);

namespace Yireo\DisableLog2\Test\Integration\Controller;

use Magento\Customer\Api\AccountManagementInterface;
use Magento\Customer\Model\ResourceModel\Customer as CustomerResource;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Customer\Test\Fixture\Customer;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Exception\SessionException;
use Magento\Framework\Session\Generic as VisitorSession;
use Magento\Store\Model\ScopeInterface;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\TestCase\AbstractController;

/**
 * The core logs out other sessions of a customer after a password change, by comparing the session cutoff of the
 * customer with the creation time of the visitor in the table customer_visitor, which is no longer written
 *
 * @magentoAppArea frontend
 * @magentoDbIsolation enabled
 */
final class SessionCutoffTest extends AbstractController
{
    #[
        Config('customer/captcha/enable', 0, ScopeInterface::SCOPE_STORE),
        DataFixture(Customer::class, as: 'customer')
    ]
    public function testSessionIsInvalidatedWhenPasswordIsChangedElsewhere(): void
    {
        $customerId = $this->login();
        $this->backdateLogin();

        $this->_objectManager->get(CustomerResource::class)->updateSessionCutOff($customerId, time());

        $this->expectException(SessionException::class);
        $this->_objectManager->get(CustomerSession::class)->start();
    }

    #[
        Config('customer/captcha/enable', 0, ScopeInterface::SCOPE_STORE),
        DataFixture(Customer::class, as: 'customer')
    ]
    public function testSessionIsValidWhenLoggedInAfterPasswordChangeElsewhere(): void
    {
        $customerId = $this->login();

        $this->_objectManager->get(CustomerResource::class)->updateSessionCutOff($customerId, time() - 3600);

        $customerSession = $this->_objectManager->get(CustomerSession::class);
        $customerSession->start();
        $this->assertTrue($customerSession->isLoggedIn());
    }

    #[
        Config('customer/captcha/enable', 0, ScopeInterface::SCOPE_STORE),
        DataFixture(Customer::class, as: 'customer')
    ]
    public function testSessionThatChangesThePasswordStaysValid(): void
    {
        $customerId = $this->login();
        $this->backdateLogin();

        $visitorSession = $this->_objectManager->get(VisitorSession::class);
        $visitorData = $visitorSession->getVisitorData();
        $this->_objectManager->get(AccountManagementInterface::class)
            ->changePasswordById($customerId, 'password', 'NewPassword123!');
        $visitorSession->setVisitorData($visitorData);

        $customerSession = $this->_objectManager->get(CustomerSession::class);
        $customerSession->start();
        $this->assertTrue($customerSession->isLoggedIn());
    }

    private function login(): int
    {
        $customer = DataFixtureStorageManager::getStorage()->get('customer');
        $this->getRequest()->setMethod(HttpRequest::METHOD_POST);
        $this->getRequest()->setPostValue([
            'login' => [
                'username' => $customer->getEmail(),
                'password' => 'password',
            ],
        ]);
        $this->dispatch('customer/account/loginPost');

        $customerSession = $this->_objectManager->get(CustomerSession::class);
        $this->assertTrue($customerSession->isLoggedIn());

        return (int)$customerSession->getCustomerId();
    }

    private function backdateLogin(): void
    {
        $visitorSession = $this->_objectManager->get(VisitorSession::class);
        $visitorData = $visitorSession->getVisitorData();
        $this->assertArrayHasKey('created_at', $visitorData);
        $visitorData['created_at'] = date('Y-m-d H:i:s', time() - 3600);
        $visitorSession->setVisitorData($visitorData);
    }
}
