<?php

declare(strict_types=1);

namespace Yireo\DisableLog2\Test\Integration\Controller;

use Magento\Catalog\Test\Fixture\Product;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Customer\Test\Fixture\Customer;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Session\Generic as VisitorSession;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\TestCase\AbstractController;

/**
 * @magentoAppArea frontend
 * @magentoDbIsolation enabled
 */
final class CompareListBindingTest extends AbstractController
{
    #[
        DataFixture(Product::class, as: 'product'),
        DataFixture(Customer::class, as: 'customer')
    ]
    public function testGuestCompareListIsMovedToCustomerOnLogin(): void
    {
        $storage = DataFixtureStorageManager::getStorage();
        $productId = (int)$storage->get('product')->getId();
        $customer = $storage->get('customer');

        $this->getRequest()->setMethod(HttpRequest::METHOD_POST);
        $this->getRequest()->setPostValue([
            'product' => $productId,
            'form_key' => $this->_objectManager->get(FormKey::class)->getFormKey(),
        ]);
        $this->dispatch('catalog/product_compare/add');

        $visitorId = (int)($this->_objectManager->get(VisitorSession::class)->getVisitorData()['visitor_id'] ?? 0);
        $this->assertGreaterThan(0, $visitorId);
        $this->assertSame([$productId], $this->getComparedProductIds('visitor_id', $visitorId));

        $customerSession = $this->_objectManager->get(CustomerSession::class);
        $customerSession->setCustomerAsLoggedIn($customer);
        $this->assertTrue($customerSession->isLoggedIn());

        $this->assertSame([$productId], $this->getComparedProductIds('customer_id', (int)$customer->getId()));
    }

    private function getComparedProductIds(string $column, int $value): array
    {
        $resource = $this->_objectManager->get(ResourceConnection::class);
        $connection = $resource->getConnection();
        $select = $connection->select()
            ->from($resource->getTableName('catalog_compare_item'), ['product_id'])
            ->where($column . ' = ?', $value);

        return array_map('intval', $connection->fetchCol($select));
    }
}
