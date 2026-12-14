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

namespace Mageplaza\Smtp\Cron;

use Exception;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Mageplaza\Smtp\Helper\Data;
use Mageplaza\Smtp\Model\ResourceModel\Log as LogResource;
use Psr\Log\LoggerInterface;

/**
 * Class ClearLog
 * @package Mageplaza\Smtp\Cron
 */
class ClearLog
{
    /**
     * @var LoggerInterface
     */
    protected $logger;

    /**
     * @var Data
     */
    protected $helper;

    /**
     * @var LogResource
     */
    protected $logResource;

    /**
     * @var DateTime
     */
    protected $date;

    /**
     * ClearLog constructor.
     *
     * @param LoggerInterface $logger
     * @param DateTime $date
     * @param LogResource $logResource
     * @param Data $helper
     */
    public function __construct(
        LoggerInterface $logger,
        DateTime $date,
        LogResource $logResource,
        Data $helper
    ) {
        $this->logger        = $logger;
        $this->date          = $date;
        $this->logResource   = $logResource;
        $this->helper        = $helper;
    }

    /**
     * Clean Email Log after X day(s)
     *
     * @return $this
     */
    public function execute()
    {
        if (!$this->helper->isEnabled()) {
            return $this;
        }

        $day = (int) $this->helper->getConfigGeneral('clean_email');
        if (isset($day) && $day > 0) {
            $timeEnd = strtotime($this->date->date()) - $day * 24 * 60 * 60;

            $connection = $this->logResource->getConnection();
            $table      = $this->logResource->getMainTable();
            $createdAt  = date('Y-m-d H:i:s', $timeEnd);

            try {
                do {
                    $deleted = $connection->query(
                        'DELETE FROM ' . $connection->quoteIdentifier($table) . ' WHERE created_at <= ? LIMIT 1000',
                        [$createdAt]
                    )->rowCount();
                } while ($deleted > 0);
            } catch (Exception $e) {
                $this->logger->critical($e);
            }
        }

        return $this;
    }
}
