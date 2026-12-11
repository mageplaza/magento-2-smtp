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

namespace Mageplaza\Smtp\Controller\Proxy;

use Exception;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Controller\ResultInterface;
use Mageplaza\Smtp\Helper\Data;
use Mageplaza\Smtp\Helper\EmailMarketing;

/**
 * Class Index
 * @package Mageplaza\Smtp\Controller\Proxy
 */
class Index extends Action implements HttpGetActionInterface
{
    /**
     * @var EmailMarketing
     */
    protected $helperEmailMarketing;

    /**
     * @var RawFactory
     */
    protected $resultRawFactory;

    /**
     * Index constructor.
     *
     * @param Context $context
     * @param EmailMarketing $helperEmailMarketing
     * @param RawFactory $resultRawFactory
     */
    public function __construct(
        Context $context,
        EmailMarketing $helperEmailMarketing,
        RawFactory $resultRawFactory
    ) {
        $this->helperEmailMarketing = $helperEmailMarketing;
        $this->resultRawFactory     = $resultRawFactory;

        parent::__construct($context);
    }

    const PATH_PATTERN = '#^[A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+)*(?:/[A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+)*)*\z#';

    const ALLOWED_TYPES = [
        'application/json',
        'text/javascript',
        'application/javascript',
        'text/css'
    ];

    /**
     * @return ResponseInterface|ResultInterface
     */
    public function execute()
    {
        try {
            $params = $this->getRequest()->getParams();
            $url    = EmailMarketing::PROXY_URL;
            if ((isset($params['path']) && !$this->isValidPath($params['path']))
                || (isset($params['type']) && !$this->isAllowedType($params['type']))
            ) {
                return $this->getResponse()->representJson(Data::jsonEncode([]));
            }

            if (isset($params['path'])) {
                $url = EmailMarketing::PROXY_URL . $params['path'];
            }

            $response = $this->helperEmailMarketing->sendRequestProxy($url, $params);
            if (isset($params['type'])) {
                $result = $this->resultRawFactory->create();
                $result->setHeader('content-type', $params['type']);
                $result->setContents($response);

                return $result;
            }
        } catch (Exception $e) {
            $response = [];
        }

        return $this->getResponse()->representJson(Data::jsonEncode($response));
    }

    /**
     * @param mixed $path
     *
     * @return bool
     */
    protected function isValidPath($path)
    {
        return is_string($path) && preg_match(self::PATH_PATTERN, $path) === 1;
    }

    /**
     * @param mixed $type
     *
     * @return bool
     */
    protected function isAllowedType($type)
    {
        return is_string($type) && in_array($type, self::ALLOWED_TYPES, true);
    }
}
