<?php

declare(strict_types=1);

namespace Yireo\DisableLog2\Test\Unit\Plugin\Customer\ResourceModel;

use Magento\Customer\Model\ResourceModel\Visitor as VisitorResourceModel;
use Magento\Framework\Session\Generic as VisitorSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Yireo\DisableLog2\Plugin\Customer\ResourceModel\VisitorCreatedAt;

final class VisitorCreatedAtTest extends TestCase
{
    private const SESSION_KEY = 'disable_log2_visitor_created_at';

    public function testAroundFetchCreatedAtReturnsCreatedAtOfVisitorData(): void
    {
        $session = $this->createSession(['visitor_id' => 42, 'created_at' => '2026-01-01 10:00:00']);

        $result = $this->fetchCreatedAt($session, 42);
        $this->assertSame(strtotime('2026-01-01 10:00:00'), $result);
    }

    public function testAroundFetchCreatedAtReturnsUpdatedCreatedAtWhenItIsLater(): void
    {
        $session = $this->createSession(['visitor_id' => 42, 'created_at' => '2026-01-01 10:00:00'], 1800000000);

        $this->assertSame(1800000000, $this->fetchCreatedAt($session, 42));
    }

    public function testAroundFetchCreatedAtReturnsLoginTimeWhenItIsLater(): void
    {
        $session = $this->createSession(['visitor_id' => 42, 'created_at' => '2026-01-01 10:00:00'], 1700000000);

        $this->assertSame(strtotime('2026-01-01 10:00:00'), $this->fetchCreatedAt($session, 42));
    }

    public function testAroundFetchCreatedAtReturnsUpdatedCreatedAtWithoutLoginTime(): void
    {
        $session = $this->createSession(['visitor_id' => 42], 1800000000);

        $this->assertSame(1800000000, $this->fetchCreatedAt($session, 42));
    }

    public function testAroundFetchCreatedAtProceedsForOtherVisitor(): void
    {
        $session = $this->createSession(['visitor_id' => 42, 'created_at' => '2026-01-01 10:00:00'], 1800000000);

        $this->assertSame(123, $this->fetchCreatedAt($session, 43, 123));
    }

    public function testAroundFetchCreatedAtProceedsWithoutVisitorData(): void
    {
        $this->assertNull($this->fetchCreatedAt($this->createSession(null), 42, null));
    }

    public function testAroundFetchCreatedAtProceedsWithoutCreatedAt(): void
    {
        $session = $this->createSession(['visitor_id' => 42]);

        $this->assertSame(123, $this->fetchCreatedAt($session, 42, 123));
    }

    public function testAfterUpdateCreatedAtStoresTimestampForCurrentVisitor(): void
    {
        $session = $this->createSession(['visitor_id' => 42]);
        $session->expects($this->once())->method('__call')->with('setData', [self::SESSION_KEY, 1800000000]);

        $plugin = new VisitorCreatedAt($session);
        $plugin->afterUpdateCreatedAt($this->createMock(VisitorResourceModel::class), null, 42, 1800000000);
    }

    public function testAfterUpdateCreatedAtIgnoresOtherVisitor(): void
    {
        $session = $this->createSession(['visitor_id' => 42]);
        $session->expects($this->never())->method('__call');

        $plugin = new VisitorCreatedAt($session);
        $plugin->afterUpdateCreatedAt($this->createMock(VisitorResourceModel::class), null, 43, 1800000000);
    }

    private function fetchCreatedAt(VisitorSession $session, int $visitorId, ?int $proceedResult = -1): ?int
    {
        $proceed = function (int $id) use ($visitorId, $proceedResult): ?int {
            $this->assertSame($visitorId, $id);
            if ($proceedResult === -1) {
                $this->fail('The original fetchCreatedAt() should not be called');
            }

            return $proceedResult;
        };

        $plugin = new VisitorCreatedAt($session);

        return $plugin->aroundFetchCreatedAt($this->createMock(VisitorResourceModel::class), $proceed, $visitorId);
    }

    private function createSession(?array $visitorData, ?int $updatedCreatedAt = null): VisitorSession&MockObject
    {
        $session = $this->createMock(VisitorSession::class);
        $session->method('getData')->willReturnMap([
            ['visitor_data', false, $visitorData],
            [self::SESSION_KEY, false, $updatedCreatedAt],
        ]);

        return $session;
    }
}
