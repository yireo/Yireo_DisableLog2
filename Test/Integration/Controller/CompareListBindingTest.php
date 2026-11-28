<?php

declare(strict_types=1);

namespace Yireo\DisableLog2\Test\Integration\Controller;

use Magento\Catalog\Test\Fixture\Product;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Customer\Test\Fixture\Customer;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Session\Generic as VisitorSession;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * @magentoAppArea frontend
 * @magentoDbIsolation enabled
 * @magentoAppIsolation enabled
 */
final class CompareListBindingTest extends TestCase
{
    use DispatchPostTrait;

    private ObjectManagerInterface $objectManager;

    protected function setUp(): void
    {
        $this->objectManager = Bootstrap::getObjectManager();
    }

    #[
        DataFixture(Product::class, as: 'product'),
        DataFixture(Customer::class, as: 'customer')
    ]
    public function testGuestCompareListIsMovedToCustomerOnLogin(): void
    {
        $storage = DataFixtureStorageManager::getStorage();
        $productId = (int)$storage->get('product')->getId();
        $customer = $storage->get('customer');

        $this->dispatchPost('catalog/product_compare/add', ['product' => $productId]);

        $visitorId = (int)($this->objectManager->get(VisitorSession::class)->getVisitorData()['visitor_id'] ?? 0);
        $this->assertGreaterThan(0, $visitorId);
        $this->assertSame([$productId], $this->getComparedProductIds('visitor_id', $visitorId));

        $customerSession = $this->objectManager->get(CustomerSession::class);
        $customerSession->setCustomerAsLoggedIn($customer);
        $this->assertTrue($customerSession->isLoggedIn());

        $this->assertSame([$productId], $this->getComparedProductIds('customer_id', (int)$customer->getId()));
    }

    private function getComparedProductIds(string $column, int $value): array
    {
        $resource = $this->objectManager->get(ResourceConnection::class);
        $connection = $resource->getConnection();
        $select = $connection->select()
            ->from($resource->getTableName('catalog_compare_item'), ['product_id'])
            ->where($column . ' = ?', $value);

        return array_map('intval', $connection->fetchCol($select));
    }
}
