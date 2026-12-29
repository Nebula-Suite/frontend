<?php

declare(strict_types=1);

namespace Nebula\Reviews\Test\Unit\Controller\Request;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Message\ManagerInterface;
use Nebula\Reviews\Controller\Request\Optout;
use Nebula\Reviews\Model\Request\OptOutLink;
use Nebula\Reviews\Model\ResourceModel\OptOut as OptOutResource;
use PHPUnit\Framework\TestCase;

class OptoutTest extends TestCase
{
    private const EMAIL = 'jane@example.com';

    public function testValidKeyStoresTheOptOut(): void
    {
        $optOut = $this->createMock(OptOutResource::class);
        $optOut->expects(self::once())->method('add')->with(self::EMAIL);
        $messages = $this->createMock(ManagerInterface::class);
        $messages->expects(self::once())->method('addSuccessMessage');

        $this->controller(true, $optOut, $messages)->execute();
    }

    public function testInvalidKeyStoresNothing(): void
    {
        $optOut = $this->createMock(OptOutResource::class);
        $optOut->expects(self::never())->method('add');
        $messages = $this->createMock(ManagerInterface::class);
        $messages->expects(self::once())->method('addErrorMessage');

        $this->controller(false, $optOut, $messages)->execute();
    }

    /**
     * @param bool $valid
     * @param OptOutResource $optOut
     * @param ManagerInterface $messages
     * @return Optout
     */
    private function controller(bool $valid, OptOutResource $optOut, ManagerInterface $messages): Optout
    {
        $request = $this->createMock(RequestInterface::class);
        $request->method('getParam')->willReturnMap([['email', '', self::EMAIL], ['key', '', 'key']]);
        $link = $this->createMock(OptOutLink::class);
        $link->method('isValid')->with(self::EMAIL, 'key')->willReturn($valid);
        $redirect = $this->createMock(Redirect::class);
        $redirect->method('setPath')->willReturnSelf();
        $redirects = $this->createMock(RedirectFactory::class);
        $redirects->method('create')->willReturn($redirect);

        return new Optout($request, $link, $optOut, $messages, $redirects);
    }
}
