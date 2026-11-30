<?php
/**
 * Mageplaza
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Mageplaza.com license that is
 * available through the world-wide-web at this URL:
 * https://www.mageplaza.com/LICENSE.txt
 *
 * DISCLAIMER
 *
 * Do not edit or add to this file if you wish to upgrade this extension to newer
 * version in the future.
 *
 * @category    Mageplaza
 * @package     Mageplaza_Smtp
 * @copyright   Copyright (c) Mageplaza (https://www.mageplaza.com/)
 * @license     https://www.mageplaza.com/LICENSE.txt
 */
declare(strict_types=1);

namespace Mageplaza\Smtp\Test\Unit\Controller\AbandonedCart;

use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\ResourceModel\Quote as QuoteResource;
use Magento\Quote\Model\ResourceModel\Quote\Collection;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Mageplaza\Smtp\Controller\AbandonedCart\Recover;
use Mageplaza\Smtp\Helper\Data;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;

#[CoversClass(Recover::class)]
#[AllowMockObjectsWithoutExpectations]
class RecoverTest extends TestCase
{
    private const TOKEN = 'AbCdEfGhIjKlMnOpQrStUvWxYz012345';

    private const NOW = 1764500000;

    private QuoteResource&MockObject $quoteResource;

    private CustomerSession&MockObject $customerSession;

    private function buildController(Quote $quote, ?int $loggedInCustomerId = null): Recover
    {
        $helper = $this->createMock(Data::class);
        $helper->method('isEnableEmailMarketing')->willReturn(true);

        $store = $this->createMock(StoreInterface::class);
        $store->method('getId')->willReturn(1);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $collection = $this->createMock(Collection::class);
        $collection->method('addFieldToFilter')->willReturnSelf();
        $collection->method('getFirstItem')->willReturn($quote);

        $dateTime = $this->createMock(DateTime::class);
        $dateTime->method('gmtTimestamp')->willReturn(self::NOW);

        $this->quoteResource   = $this->createMock(QuoteResource::class);
        $this->customerSession = $this->createMock(CustomerSession::class);
        $this->customerSession->method('isLoggedIn')->willReturn($loggedInCustomerId !== null);
        $this->customerSession->method('getId')->willReturn($loggedInCustomerId);
        $this->customerSession->method('loginById')->willReturn(true);

        $controller = $this->getMockBuilder(Recover::class)
            ->disableOriginalConstructor()
            ->onlyMethods([])
            ->getMock();
        foreach ([
            'helperData'      => $helper,
            'storeManager'    => $storeManager,
            'quoteCollection' => $collection,
            'quoteResource'   => $this->quoteResource,
            'customerSession' => $this->customerSession,
            'dateTime'        => $dateTime,
        ] as $property => $value) {
            (new ReflectionProperty(Recover::class, $property))->setValue($controller, $value);
        }

        return $controller;
    }

    private function buildQuote(int $updatedAgo): Quote
    {
        $quote = $this->getMockBuilder(Quote::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getId'])
            ->getMock();
        $quote->method('getId')->willReturn(12);
        $quote->setData([            'is_active'         => 1,
            'customer_id'       => 7,
            'mp_smtp_ace_token' => self::TOKEN,
            'updated_at'        => date('Y-m-d H:i:s', self::NOW - $updatedAgo),
        ]);

        return $quote;
    }

    private function link(): string
    {
        return self::TOKEN . '_' . base64_encode('12');
    }

    public function testValidLinkLogsInOnceAndRotatesToken(): void
    {
        $quote      = $this->buildQuote(3600);
        $controller = $this->buildController($quote);
        $this->quoteResource->expects($this->once())->method('save')->with($quote);
        $this->customerSession->expects($this->once())->method('loginById')->with(7);

        $this->assertTrue($controller->recover($this->link()));
        $this->assertNull($quote->getData('mp_smtp_ace_token'));
    }

    public function testUsedLinkIsRejected(): void
    {
        $quote = $this->buildQuote(3600);
        $quote->setData('mp_smtp_ace_token', 'ZZZZEfGhIjKlMnOpQrStUvWxYz012345');
        $controller = $this->buildController($quote);
        $this->customerSession->expects($this->never())->method('loginById');

        $this->expectExceptionMessage('This link has expired or has already been used.');
        $controller->recover($this->link());
    }

    public function testExpiredLinkIsRejected(): void
    {
        $controller = $this->buildController($this->buildQuote(Recover::TOKEN_LIFETIME + 1));
        $this->quoteResource->expects($this->never())->method('save');
        $this->customerSession->expects($this->never())->method('loginById');

        $this->expectExceptionMessage('This link has expired or has already been used.');
        $controller->recover($this->link());
    }

    public function testFailedTokenRotationDoesNotLogIn(): void
    {
        $controller = $this->buildController($this->buildQuote(60));
        $this->quoteResource->method('save')->willThrowException(new RuntimeException('db down'));
        $this->customerSession->expects($this->never())->method('loginById');

        $this->expectExceptionMessage('An error occurred while recovering your cart.');
        $controller->recover($this->link());
    }

    public function testOtherLoggedInAccountDoesNotBurnLink(): void
    {
        $quote      = $this->buildQuote(3600);
        $controller = $this->buildController($quote, 99);
        $this->quoteResource->expects($this->never())->method('save');
        $this->customerSession->expects($this->never())->method('loginById');

        $this->assertFalse($controller->recover($this->link()));
        $this->assertSame(self::TOKEN, $quote->getData('mp_smtp_ace_token'));
    }

    public function testOwnerAlreadyLoggedInRotatesToken(): void
    {
        $quote      = $this->buildQuote(3600);
        $controller = $this->buildController($quote, 7);
        $this->quoteResource->expects($this->once())->method('save');
        $this->customerSession->expects($this->never())->method('loginById');

        $this->assertTrue($controller->recover($this->link()));
    }
}
