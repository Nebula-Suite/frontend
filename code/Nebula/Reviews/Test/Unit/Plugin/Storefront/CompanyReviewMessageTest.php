<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Test\Unit\Plugin\Storefront;

use Magento\Customer\Model\Session;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\Message\Collection;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Message\MessageInterface;
use Magento\Review\Controller\Product\Post;
use Nebula\Reviews\Model\CompanyReviewRule;
use Nebula\Reviews\Model\ParentProduct;
use Nebula\Reviews\Plugin\Storefront\CompanyReviewMessage;
use PHPUnit\Framework\TestCase;

class CompanyReviewMessageTest extends TestCase
{
    public function testRefusedReviewShowsTheReasonAndIsNotPosted(): void
    {
        $rule = $this->createStub(CompanyReviewRule::class);
        $rule->method('companyFor')->willThrowException(new GraphQlInputException(__('Acme BV already reviewed this product.')));
        $messages = $this->createMock(ManagerInterface::class);
        $messages->expects(self::once())->method('addErrorMessage')->with('Acme BV already reviewed this product.');
        $redirect = $this->createMock(Redirect::class);
        $redirect->expects(self::once())->method('setRefererUrl')->willReturnSelf();
        $redirects = $this->createStub(RedirectFactory::class);
        $redirects->method('create')->willReturn($redirect);

        $result = $this->plugin(5, $rule, $messages, $redirects)->aroundExecute(
            $this->post(17),
            static fn () => self::fail('A refused review must not reach the controller.')
        );

        self::assertSame($redirect, $result);
    }

    public function testAllowedCompanyReachesTheController(): void
    {
        $rule = $this->createStub(CompanyReviewRule::class);
        $rule->method('companyFor')->willReturn(['id' => 3, 'name' => 'Acme BV']);
        $messages = $this->createMock(ManagerInterface::class);
        $messages->expects(self::never())->method('addErrorMessage');
        $proceeded = 0;

        $result = $this->plugin(5, $rule, $messages)->aroundExecute(
            $this->post(17),
            function () use (&$proceeded) {
                $proceeded++;

                return 'posted';
            }
        );

        self::assertSame('posted', $result);
        self::assertSame(1, $proceeded);
    }

    public function testParallelSubmitReplacesTheGenericMessage(): void
    {
        $rule = $this->createStub(CompanyReviewRule::class);
        $rule->method('companyFor')->willReturn(['id' => 3, 'name' => 'Acme BV']);
        $rule->method('takeRacedMessage')->willReturn('Acme BV already reviewed this product.');
        $generic = $this->message(MessageInterface::TYPE_ERROR, 'We can\'t post your review right now.');
        $other = $this->message(MessageInterface::TYPE_NOTICE, 'Something else on the page.');
        $sticky = $this->message(MessageInterface::TYPE_ERROR, 'Sticky.', true);
        $collection = $this->createStub(Collection::class);
        $collection->method('getItems')->willReturn([$generic, $other, $sticky]);
        $messages = $this->createMock(ManagerInterface::class);
        $messages->expects(self::once())->method('getMessages')->with(true)->willReturn($collection);
        $messages->expects(self::once())->method('addMessage')->with($other);
        $messages->expects(self::once())->method('addErrorMessage')->with('Acme BV already reviewed this product.');

        $this->plugin(5, $rule, $messages)->aroundExecute($this->post(17), static fn () => 'posted');
    }

    private function message(string $type, string $text, bool $sticky = false): MessageInterface
    {
        $message = $this->createStub(MessageInterface::class);
        $message->method('getType')->willReturn($type);
        $message->method('getText')->willReturn($text);
        $message->method('getIsSticky')->willReturn($sticky);

        return $message;
    }

    public function testVariantIsCheckedOnItsParent(): void
    {
        $rule = $this->createMock(CompanyReviewRule::class);
        $rule->expects(self::once())->method('companyFor')->with(5, 7)->willReturn(null);

        $result = $this->plugin(5, $rule)->aroundExecute($this->post(17), static fn () => 'posted');

        self::assertSame('posted', $result);
    }

    public function testGuestGoesStraightToTheController(): void
    {
        $rule = $this->createMock(CompanyReviewRule::class);
        $rule->expects(self::never())->method('companyFor');

        self::assertSame('posted', $this->plugin(0, $rule)->aroundExecute($this->post(17), static fn () => 'posted'));
    }

    private function plugin(
        int $customerId,
        CompanyReviewRule $rule,
        ?ManagerInterface $messages = null,
        ?RedirectFactory $redirects = null
    ): CompanyReviewMessage {
        $session = $this->createStub(Session::class);
        $session->method('getCustomerId')->willReturn($customerId);
        $parents = $this->createStub(ParentProduct::class);
        $parents->method('resolve')->willReturnMap([[17, 7]]);

        return new CompanyReviewMessage(
            $session,
            $rule,
            $parents,
            $messages ?? $this->createStub(ManagerInterface::class),
            $redirects ?? $this->createStub(RedirectFactory::class)
        );
    }

    private function post(int $productId): Post
    {
        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnMap([['id', null, $productId]]);
        $post = $this->createStub(Post::class);
        $post->method('getRequest')->willReturn($request);

        return $post;
    }
}
