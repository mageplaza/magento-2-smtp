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

namespace Mageplaza\Smtp\Test\Unit\Cron;

use Exception;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Mageplaza\Smtp\Cron\ClearLog;
use Mageplaza\Smtp\Helper\Data;
use Mageplaza\Smtp\Model\ResourceModel\Log as LogResource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Zend_Db_Statement_Interface;

#[CoversClass(ClearLog::class)]
class ClearLogTest extends TestCase
{
    private LoggerInterface&MockObject $logger;
    private DateTime&MockObject $date;
    private LogResource&MockObject $logResource;
    private AdapterInterface&MockObject $connection;
    private Data&MockObject $helper;
    private ClearLog $cron;

    protected function setUp(): void
    {
        $this->logger            = $this->createMock(LoggerInterface::class);
        $this->date               = $this->createMock(DateTime::class);
        $this->connection         = $this->createMock(AdapterInterface::class);
        $this->logResource        = $this->createMock(LogResource::class);
        $this->logResource->method('getConnection')->willReturn($this->connection);
        $this->logResource->method('getMainTable')->willReturn('mageplaza_smtp_log');
        $this->helper             = $this->createMock(Data::class);

        $this->cron = new ClearLog(
            $this->logger,
            $this->date,
            $this->logResource,
            $this->helper
        );
    }

    public function testExecuteReturnsSelfWhenModuleDisabled(): void
    {
        $this->helper->method('isEnabled')->willReturn(false);
        $this->logResource->expects($this->never())->method('getConnection');

        $this->assertSame($this->cron, $this->cron->execute());
    }

    public function testExecuteSkipsQueryWhenRetentionIsZero(): void
    {
        $this->helper->method('isEnabled')->willReturn(true);
        $this->helper->method('getConfigGeneral')->with('clean_email')->willReturn('0');
        $this->logResource->expects($this->never())->method('getConnection');

        $this->assertSame($this->cron, $this->cron->execute());
    }

    public function testExecuteDeletesInBatchesUntilNothingLeft(): void
    {
        $this->helper->method('isEnabled')->willReturn(true);
        $this->helper->method('getConfigGeneral')->with('clean_email')->willReturn('30');
        $this->date->method('date')->willReturn('2026-07-14 00:00:00');

        $statements = [];
        foreach ([1000, 1000, 400, 0] as $count) {
            $statement = $this->createMock(Zend_Db_Statement_Interface::class);
            $statement->method('rowCount')->willReturn($count);
            $statements[] = $statement;
        }

        $this->connection->method('quoteIdentifier')->willReturnArgument(0);
        $this->connection->expects($this->exactly(4))
            ->method('query')
            ->with($this->stringContains('DELETE FROM mageplaza_smtp_log WHERE created_at <= ? LIMIT 1000'))
            ->willReturnOnConsecutiveCalls(...$statements);

        $this->assertSame($this->cron, $this->cron->execute());
    }

    public function testExecuteLogsDeleteFailure(): void
    {
        $this->helper->method('isEnabled')->willReturn(true);
        $this->helper->method('getConfigGeneral')->with('clean_email')->willReturn('30');
        $this->date->method('date')->willReturn('2026-07-14 00:00:00');

        $this->connection->method('quoteIdentifier')->willReturnArgument(0);
        $this->connection->method('query')->willThrowException(new Exception('locked'));

        $this->logger->expects($this->once())->method('critical')->with($this->isInstanceOf(Exception::class));

        $this->assertSame($this->cron, $this->cron->execute());
    }
}
