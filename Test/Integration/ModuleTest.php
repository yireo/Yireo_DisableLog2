<?php

declare(strict_types=1);

namespace Yireo\DisableLog2\Test\Integration;

use Magento\Customer\Model\Logger as CustomerLogger;
use Magento\Customer\Model\ResourceModel\Visitor as VisitorResource;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\Interception\PluginList;
use PHPUnit\Framework\TestCase;
use Yireo\DisableLog2\Plugin\Customer\Logger as LoggerPlugin;
use Yireo\DisableLog2\Plugin\Customer\ResourceModel\Visitor as VisitorPlugin;
use Yireo\DisableLog2\Plugin\Customer\ResourceModel\VisitorCreatedAt as VisitorCreatedAtPlugin;
use Yireo\IntegrationTestHelper\Test\Integration\Traits\AssertInterceptorPluginIsRegistered;
use Yireo\IntegrationTestHelper\Test\Integration\Traits\AssertModuleIsEnabled;
use Yireo\IntegrationTestHelper\Test\Integration\Traits\AssertModuleIsRegistered;

final class ModuleTest extends TestCase
{
    use AssertInterceptorPluginIsRegistered;
    use AssertModuleIsEnabled;
    use AssertModuleIsRegistered;

    private const LOGGER_PLUGIN = 'Yireo_DisableLog2_Plugin_Customer_Logger';
    private const VISITOR_PLUGIN = 'Yireo_DisableLog2_Plugin_Customer_ResourceModel_Visitor';
    private const VISITOR_CREATED_AT_PLUGIN = 'Yireo_DisableLog2_Plugin_Customer_ResourceModel_VisitorCreatedAt';

    public function testIfModuleIsEnabled(): void
    {
        foreach (['Magento_Backend', 'Magento_Config', 'Magento_Customer', 'Magento_Store', 'Yireo_DisableLog2'] as $moduleName) {
            $this->assertModuleIsRegistered($moduleName);
            $this->assertModuleIsEnabled($moduleName);
        }
    }

    /**
     * @magentoAppArea frontend
     */
    public function testPluginsAreRegisteredInFrontend(): void
    {
        $this->assertInterceptorPluginIsRegistered(CustomerLogger::class, LoggerPlugin::class, self::LOGGER_PLUGIN);
        $this->assertInterceptorPluginIsRegistered(VisitorResource::class, VisitorPlugin::class, self::VISITOR_PLUGIN);
        $this->assertInterceptorPluginIsRegistered(
            VisitorResource::class,
            VisitorCreatedAtPlugin::class,
            self::VISITOR_CREATED_AT_PLUGIN
        );
    }

    /**
     * @magentoAppArea adminhtml
     */
    public function testOnlyLoggerPluginIsRegisteredInAdminhtml(): void
    {
        $this->assertOnlyLoggerPluginIsRegistered();
    }

    /**
     * @magentoAppArea webapi_rest
     */
    public function testOnlyLoggerPluginIsRegisteredInWebapiRest(): void
    {
        $this->assertOnlyLoggerPluginIsRegistered();
    }

    /**
     * @magentoAppArea crontab
     */
    public function testOnlyLoggerPluginIsRegisteredInCrontab(): void
    {
        $this->assertOnlyLoggerPluginIsRegistered();
    }

    private function assertOnlyLoggerPluginIsRegistered(): void
    {
        $this->assertInterceptorPluginIsRegistered(CustomerLogger::class, LoggerPlugin::class, self::LOGGER_PLUGIN);

        $plugins = Bootstrap::getObjectManager()->get(PluginList::class)->get(VisitorResource::class, []);
        $this->assertArrayNotHasKey(self::VISITOR_PLUGIN, $plugins);
        $this->assertArrayNotHasKey(self::VISITOR_CREATED_AT_PLUGIN, $plugins);
    }
}
