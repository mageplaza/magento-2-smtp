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

namespace Mageplaza\Smtp\CustomerData;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Customer\CustomerData\SectionSourceInterface;
use Magento\Customer\Model\Session as CustomerSession;
use Mageplaza\Smtp\Helper\EmailMarketing;

/**
 * Class Customer
 * @package Mageplaza\Smtp\CustomerData
 */
class Customer implements SectionSourceInterface
{
    /**
     * @var CustomerSession
     */
    protected $customerSession;

    /**
     * @var CheckoutSession
     */
    protected $checkoutSession;

    /**
     * @var EmailMarketing
     */
    protected $helperEmailMarketing;

    /**
     * Customer constructor.
     *
     * @param CustomerSession $customerSession
     * @param CheckoutSession $checkoutSession
     * @param EmailMarketing $helperEmailMarketing
     */
    public function __construct(
        CustomerSession $customerSession,
        CheckoutSession $checkoutSession,
        EmailMarketing $helperEmailMarketing
    ) {
        $this->customerSession      = $customerSession;
        $this->checkoutSession      = $checkoutSession;
        $this->helperEmailMarketing = $helperEmailMarketing;
    }

    /**
     * @return array
     */
    public function getSectionData()
    {
        if (!$this->helperEmailMarketing->isEnableEmailMarketing()) {
            return [];
        }

        if ($this->customerSession->isLoggedIn()) {
            $source = $this->customerSession->getCustomer();
            $email  = $source->getData('email');
        } else {
            $quote  = $this->checkoutSession->getQuote();
            $source = $quote->getShippingAddress();
            $email  = $source->getData('email')
                ?: $quote->getData('customer_email')
                ?: $quote->getBillingAddress()->getData('email');
        }

        return [
            'email'     => (string) $email,
            'firstname' => (string) $source->getData('firstname'),
            'lastname'  => (string) $source->getData('lastname')
        ];
    }
}
