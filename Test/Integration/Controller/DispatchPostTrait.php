<?php

declare(strict_types=1);

namespace Yireo\DisableLog2\Test\Integration\Controller;

use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Data\Form\FormKey;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\ObjectManager as TestObjectManager;
use RuntimeException;

/**
 * Dispatch a POST request like Magento\TestFramework\TestCase\AbstractController, which is not autoloadable outside
 * of the integration test framework
 */
trait DispatchPostTrait
{
    private function dispatchPost(string $uri, array $postValues): void
    {
        $objectManager = Bootstrap::getObjectManager();
        if (!$objectManager instanceof TestObjectManager) {
            throw new RuntimeException('Object manager is not the test framework object manager');
        }

        $objectManager->removeSharedInstance(ResponseInterface::class);
        $objectManager->removeSharedInstance(RequestInterface::class);

        $request = $objectManager->get(RequestInterface::class);
        if (!$request instanceof HttpRequest) {
            throw new RuntimeException('Request is not an HTTP request');
        }

        $request->setDispatched(false);
        $request->setRequestUri($uri);
        $request->setMethod(HttpRequest::METHOD_POST);
        $request->setPostValue($postValues + ['form_key' => $objectManager->get(FormKey::class)->getFormKey()]);

        Bootstrap::getInstance()->runApp();
    }
}
