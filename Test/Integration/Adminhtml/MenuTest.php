<?php

declare(strict_types=1);

namespace Yireo\DisableLog2\Test\Integration\Adminhtml;

use Magento\Backend\Model\Menu\Config as MenuConfig;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * @magentoAppArea adminhtml
 */
final class MenuTest extends TestCase
{
    public function testNowOnlineMenuItemIsRemoved(): void
    {
        $menu = Bootstrap::getObjectManager()->create(MenuConfig::class)->getMenu();

        $this->assertNotNull($menu->get('Magento_Customer::customer_manage'));
        $this->assertNull($menu->get('Magento_Customer::customer_online'));
    }
}
