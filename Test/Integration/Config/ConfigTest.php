<?php

declare(strict_types=1);

namespace Yireo\DisableLog2\Test\Integration\Config;

use Magento\Config\Model\Config\Source\Yesno;
use Magento\Config\Model\Config\Structure;
use Magento\Config\Model\Config\Structure\Element\Field;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Yireo\DisableLog2\Config\Config;

final class ConfigTest extends TestCase
{
    public function testKeepCustomerLogIsDisabledByDefault(): void
    {
        $this->assertFalse(Bootstrap::getObjectManager()->create(Config::class)->keepCustomerLog());
    }

    /**
     * @magentoConfigFixture default/customer/disable_log2/keep_customer_log 1
     * @magentoConfigFixture current_store customer/disable_log2/keep_customer_log 1
     */
    public function testKeepCustomerLogCanBeEnabled(): void
    {
        $this->assertTrue(Bootstrap::getObjectManager()->create(Config::class)->keepCustomerLog());
    }

    /**
     * @magentoAppArea adminhtml
     */
    public function testKeepCustomerLogFieldIsInSystemConfiguration(): void
    {
        $field = Bootstrap::getObjectManager()->get(Structure::class)
            ->getElement('customer/disable_log2/keep_customer_log');

        $this->assertInstanceOf(Field::class, $field);
        $this->assertSame('Keep Last Login and Logout Times', (string)$field->getLabel());
        $this->assertSame(Yesno::class, $field->getData()['source_model'] ?? null);
        $this->assertTrue($field->showInDefault());
        $this->assertFalse($field->showInWebsite());
        $this->assertFalse($field->showInStore());
    }
}
