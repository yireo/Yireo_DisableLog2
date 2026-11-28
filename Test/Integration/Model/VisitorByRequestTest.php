<?php

declare(strict_types=1);

namespace Yireo\DisableLog2\Test\Integration\Model;

use Magento\Customer\Model\Visitor;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Config\ConfigOptionsListConstants;
use Magento\Framework\DataObject;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Session\Generic as VisitorSession;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * @magentoAppArea frontend
 * @magentoDbIsolation enabled
 * @magentoAppIsolation enabled
 */
final class VisitorByRequestTest extends TestCase
{
    private ObjectManagerInterface $objectManager;

    protected function setUp(): void
    {
        $this->objectManager = Bootstrap::getObjectManager();
        $this->objectManager->get(HttpRequest::class)->setMethod(HttpRequest::METHOD_POST);
    }

    public function testVisitorIdIsDerivedFromSessionIdAndKeptInSession(): void
    {
        $visitorRowsBefore = $this->countVisitorRows();
        $session = $this->objectManager->get(VisitorSession::class);

        $visitor = $this->createVisitor();
        $visitor->initByRequest(new Observer());

        $this->assertSame($this->getExpectedVisitorId((string)$session->getSessionId()), $visitor->getId());
        $this->assertSame($visitor->getId(), $session->getVisitorData()['visitor_id'] ?? null);

        $nextVisitor = $this->createVisitor();
        $nextVisitor->initByRequest(new Observer());
        $this->assertSame($visitor->getId(), $nextVisitor->getId());

        $this->assertSame($visitorRowsBefore, $this->countVisitorRows());
    }

    public function testVisitorIdChangesWhenSessionIdChanges(): void
    {
        $session = $this->objectManager->get(VisitorSession::class);

        $visitor = $this->createVisitor();
        $visitor->initByRequest(new Observer());
        $oldVisitorId = $visitor->getId();

        $session->regenerateId();
        $visitor->saveByRequest(new Observer());

        $this->assertNotSame($oldVisitorId, $visitor->getId());
        $this->assertSame($this->getExpectedVisitorId((string)$session->getSessionId()), $visitor->getId());
        $this->assertSame($visitor->getId(), $session->getVisitorData()['visitor_id'] ?? null);
    }

    public function testCustomerLoginBindingDoesNotWriteVisitor(): void
    {
        $visitorRowsBefore = $this->countVisitorRows();

        $visitor = $this->createVisitor();
        $visitor->initByRequest(new Observer());
        $visitor->bindCustomerLogin(new Observer([
            'event' => new Event(['customer' => new DataObject(['id' => 987654321])]),
        ]));
        $visitor->saveByRequest(new Observer());

        $visitorData = $this->objectManager->get(VisitorSession::class)->getVisitorData();
        $this->assertSame(987654321, (int)($visitorData['customer_id'] ?? 0));
        $this->assertNotEmpty($visitorData['created_at'] ?? null);
        $this->assertSame($visitorRowsBefore, $this->countVisitorRows());
    }

    private function createVisitor(): Visitor
    {
        return $this->objectManager->create(Visitor::class);
    }

    private function getExpectedVisitorId(string $sessionId): int
    {
        $this->assertNotSame('', $sessionId);
        $secret = (string)$this->objectManager->get(DeploymentConfig::class)
            ->get(ConfigOptionsListConstants::CONFIG_PATH_CRYPT_KEY);

        return max((int)hexdec(substr(hash_hmac('sha256', $sessionId, $secret), 0, 8)), 1);
    }

    private function countVisitorRows(): int
    {
        $resource = $this->objectManager->get(ResourceConnection::class);
        $connection = $resource->getConnection();
        $select = $connection->select()->from($resource->getTableName('customer_visitor'), ['COUNT(*)']);

        return (int)$connection->fetchOne($select);
    }
}
