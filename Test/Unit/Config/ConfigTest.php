<?php

declare(strict_types=1);

namespace Yireo\DisableLog2\Test\Unit\Config;

use Magento\Framework\App\Config\ScopeConfigInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yireo\DisableLog2\Config\Config;

final class ConfigTest extends TestCase
{
    #[DataProvider('getFlags')]
    public function testKeepCustomerLogReturnsConfigFlag(bool $flag): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->expects($this->once())
            ->method('isSetFlag')
            ->with('customer/disable_log2/keep_customer_log')
            ->willReturn($flag);

        $this->assertSame($flag, (new Config($scopeConfig))->keepCustomerLog());
    }

    public static function getFlags(): array
    {
        return [[true], [false]];
    }
}
