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

namespace Mageplaza\Smtp\Test\Unit\CustomerData;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\DataObject;
use Magento\Quote\Model\Quote;
use Mageplaza\Smtp\CustomerData\Customer;
use Mageplaza\Smtp\Helper\EmailMarketing;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(Customer::class)]
class CustomerTest extends TestCase
{
    private CustomerSession&MockObject $customerSession;
    private CheckoutSession&MockObject $checkoutSession;
    private EmailMarketing&MockObject $helperEmailMarketing;

    private Customer $section;

    protected function setUp(): void
    {
        $this->customerSession      = $this->createMock(CustomerSession::class);
        $this->checkoutSession      = $this->createMock(CheckoutSession::class);
        $this->helperEmailMarketing = $this->createMock(EmailMarketing::class);
        $this->helperEmailMarketing->method('isEnableEmailMarketing')->willReturn(true);

        $this->section = new Customer(
            $this->customerSession,
            $this->checkoutSession,
            $this->helperEmailMarketing
        );
    }

    public function testReturnsEmptyWhenMarketingDisabled(): void
    {
        $helper = $this->createMock(EmailMarketing::class);
        $helper->method('isEnableEmailMarketing')->willReturn(false);
        $this->customerSession->expects($this->never())->method('isLoggedIn');

        $section = new Customer($this->customerSession, $this->checkoutSession, $helper);

        $this->assertSame([], $section->getSectionData());
    }

    public function testReturnsShippingAddressDataForGuest(): void
    {
        $this->customerSession->method('isLoggedIn')->willReturn(false);
        $quote = $this->createMock(Quote::class);
        $quote->method('getShippingAddress')->willReturn(
            new DataObject(['email' => 'guest@example.com', 'firstname' => 'Jane', 'lastname' => 'Doe'])
        );
        $this->checkoutSession->method('getQuote')->willReturn($quote);

        $this->assertSame(
            ['email' => 'guest@example.com', 'firstname' => 'Jane', 'lastname' => 'Doe'],
            $this->section->getSectionData()
        );
    }

    public function testReturnsEmptyStringsForMissingGuestFields(): void
    {
        $this->customerSession->method('isLoggedIn')->willReturn(false);
        $quote = $this->createMock(Quote::class);
        $quote->method('getShippingAddress')->willReturn(new DataObject());
        $quote->method('getBillingAddress')->willReturn(new DataObject());
        $this->checkoutSession->method('getQuote')->willReturn($quote);

        $this->assertSame(
            ['email' => '', 'firstname' => '', 'lastname' => ''],
            $this->section->getSectionData()
        );
    }

    public function testFallsBackToQuoteEmailWhenShippingAddressHasNone(): void
    {
        $this->customerSession->method('isLoggedIn')->willReturn(false);
        $quote = $this->createMock(Quote::class);
        $quote->method('getShippingAddress')->willReturn(
            new DataObject(['firstname' => 'Gina', 'lastname' => 'Guest'])
        );
        $quote->method('getData')->with('customer_email')->willReturn('gina@example.com');
        $quote->method('getBillingAddress')->willReturn(new DataObject(['email' => 'billing@example.com']));
        $this->checkoutSession->method('getQuote')->willReturn($quote);

        $this->assertSame(
            ['email' => 'gina@example.com', 'firstname' => 'Gina', 'lastname' => 'Guest'],
            $this->section->getSectionData()
        );
    }

    public function testFallsBackToBillingEmailWhenQuoteHasNone(): void
    {
        $this->customerSession->method('isLoggedIn')->willReturn(false);
        $quote = $this->createMock(Quote::class);
        $quote->method('getShippingAddress')->willReturn(new DataObject(['firstname' => 'Gina']));
        $quote->method('getBillingAddress')->willReturn(new DataObject(['email' => 'billing@example.com']));
        $this->checkoutSession->method('getQuote')->willReturn($quote);

        $this->assertSame(
            ['email' => 'billing@example.com', 'firstname' => 'Gina', 'lastname' => ''],
            $this->section->getSectionData()
        );
    }

    public function testReturnsCustomerDataWhenLoggedIn(): void
    {
        $this->customerSession->method('isLoggedIn')->willReturn(true);
        $this->customerSession->method('getCustomer')->willReturn(
            new DataObject(['email' => 'member@example.com', 'firstname' => 'John', 'lastname' => 'Smith'])
        );
        $this->checkoutSession->expects($this->never())->method('getQuote');

        $this->assertSame(
            ['email' => 'member@example.com', 'firstname' => 'John', 'lastname' => 'Smith'],
            $this->section->getSectionData()
        );
    }
}
