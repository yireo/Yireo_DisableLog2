<?php
/**
 * DisableLog2 plugin for Magento
 *
 * @package     Yireo_DisableLog2
 * @author      Yireo (https://www.yireo.com/)
 * @copyright   Copyright 2016 Yireo (https://www.yireo.com/)
 * @license     Open Source License (OSL v3)
 */

declare(strict_types=1);

namespace Yireo\DisableLog2\Plugin\Customer\ResourceModel;

use Magento\Customer\Model\ResourceModel\Visitor as VisitorResourceModel;
use Magento\Framework\Session\Generic as VisitorSession;

/**
 * Keep the session creation time in the session, because the visitor is not saved in the table customer_visitor
 *
 * Without this, the session cutoff of the core (logging out other sessions after a password change) does not work
 */
class VisitorCreatedAt
{
    private const SESSION_KEY = 'disable_log2_visitor_created_at';

    public function __construct(
        private readonly VisitorSession $visitorSession,
    ) {
    }

    /**
     * @param VisitorResourceModel $subject
     * @param callable $proceed
     * @param int $visitorId
     * @return int|null
     */
    public function aroundFetchCreatedAt(
        VisitorResourceModel $subject,
        callable $proceed,
        int $visitorId
    ): ?int {
        if (false === $this->isCurrentVisitor($visitorId)) {
            return $proceed($visitorId);
        }

        $timestamps = [];
        $updatedCreatedAt = $this->visitorSession->getData(self::SESSION_KEY);
        if (is_numeric($updatedCreatedAt)) {
            $timestamps[] = (int)$updatedCreatedAt;
        }

        $visitorData = $this->getVisitorData();
        $loginCreatedAt = isset($visitorData['created_at']) ? strtotime((string)$visitorData['created_at']) : false;
        if (false !== $loginCreatedAt) {
            $timestamps[] = $loginCreatedAt;
        }

        if (empty($timestamps)) {
            return $proceed($visitorId);
        }

        return max($timestamps);
    }

    /**
     * @param VisitorResourceModel $subject
     * @param mixed $result
     * @param int $visitorId
     * @param int $timestamp
     * @return void
     */
    public function afterUpdateCreatedAt(
        VisitorResourceModel $subject,
        mixed $result,
        int $visitorId,
        int $timestamp
    ): void {
        if ($this->isCurrentVisitor($visitorId)) {
            $this->visitorSession->setData(self::SESSION_KEY, $timestamp);
        }
    }

    /**
     * @param int $visitorId
     * @return bool
     */
    private function isCurrentVisitor(int $visitorId): bool
    {
        $visitorData = $this->getVisitorData();

        return isset($visitorData['visitor_id']) && (int)$visitorData['visitor_id'] === $visitorId;
    }

    /**
     * @return array
     */
    private function getVisitorData(): array
    {
        $visitorData = $this->visitorSession->getData('visitor_data');

        return is_array($visitorData) ? $visitorData : [];
    }
}
